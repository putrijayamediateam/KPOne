<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Building2,
    ChartColumn,
    ChevronDown,
    ClipboardList,
    House,
    Package,
    Pill,
    Receipt,
    Settings,
    Stethoscope,
    Users,
} from '@lucide/vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { ShellArea } from '@/lib/shellMenu';

/**
 * Side panel option C (owner, 11 Dec 2026): one row per department; the open row slides its hubs down as a short indented
 * list (grid rows 0fr → 1fr, so the height animates without measuring). The rows come from the server (ShellMenu).
 */
const props = defineProps<{
    areas: ShellArea[];
    currentKey: string;
    currentHub: string | null;
    openKey: string | null;
    collapsed?: boolean;
    // On a phone a department row only opens its hubs; on the desktop it also opens the department's first hub page.
    phone?: boolean;
    approvalCount: number;
}>();

const emit = defineEmits<{ open: [key: string | null]; picked: [] }>();

const ICONS: Record<string, unknown> = {
    home: House,
    clipboard: ClipboardList,
    stethoscope: Stethoscope,
    pill: Pill,
    receipt: Receipt,
    building: Building2,
    package: Package,
    users: Users,
    chart: ChartColumn,
    settings: Settings,
};

const isOpen = (area: ShellArea) =>
    !props.collapsed && props.openKey === area.key && area.sections.length > 1;

// Desktop: a click on the department you are already in only opens or closes its list; any other department opens its first
// hub page and its list. Phone: a department with several hubs opens its list; one with a single hub opens that page.
const onRow = (event: MouseEvent, area: ShellArea) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey) {
        return;
    }

    if (
        props.phone ? area.sections.length > 1 : area.key === props.currentKey
    ) {
        event.preventDefault();
        emit('open', props.openKey === area.key ? null : area.key);

        return;
    }

    emit('open', area.key);

    if (props.phone) {
        emit('picked');
    }
};
</script>

<template>
    <ul class="space-y-0.5">
        <li v-for="area in areas" :key="area.key">
            <Tooltip v-if="collapsed">
                <TooltipTrigger as-child>
                    <Link
                        :href="area.href"
                        prefetch
                        view-transition
                        class="relative mx-auto flex size-9 items-center justify-center rounded-[14px] transition-[background-color,box-shadow,color] duration-200 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            currentKey === area.key
                                ? 'bg-card text-primary shadow-[0_1px_2px_rgb(0_0_0/0.06),0_4px_14px_rgb(0_0_0/0.08)] ring-1 ring-black/[0.04] dark:bg-white/[0.09] dark:shadow-none dark:ring-white/10'
                                : 'text-muted-foreground hover:bg-foreground/[0.05] hover:text-foreground'
                        "
                        :aria-label="area.title"
                        :aria-current="
                            currentKey === area.key ? 'page' : undefined
                        "
                        :data-area="area.key"
                        @click="emit('open', area.key)"
                    >
                        <component
                            :is="ICONS[area.icon] ?? Settings"
                            class="size-[19px]"
                            :stroke-width="1.8"
                            aria-hidden="true"
                        />
                        <span
                            v-if="area.key === 'today' && approvalCount > 0"
                            class="absolute top-1.5 right-1.5 size-2 rounded-full bg-destructive ring-2 ring-card"
                            aria-hidden="true"
                        />
                    </Link>
                </TooltipTrigger>
                <TooltipContent side="right" class="text-[12.5px]">
                    {{ area.title }}
                </TooltipContent>
            </Tooltip>
            <template v-else>
                <Link
                    :href="area.href"
                    prefetch
                    view-transition
                    class="group flex w-full items-center gap-3 rounded-[13px] px-3 text-[14px] transition-[background-color,box-shadow,color] duration-200 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="[
                        phone ? 'min-h-11' : 'min-h-9',
                        currentKey === area.key
                            ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgb(0_0_0/0.06),0_4px_14px_rgb(0_0_0/0.08)] ring-1 ring-black/[0.04] dark:bg-white/[0.09] dark:shadow-none dark:ring-white/10'
                            : 'text-foreground/85 hover:bg-foreground/[0.05]',
                    ]"
                    :aria-current="
                        currentKey === area.key && !currentHub
                            ? 'page'
                            : undefined
                    "
                    :aria-expanded="
                        area.sections.length > 1 ? isOpen(area) : undefined
                    "
                    :aria-controls="
                        area.sections.length > 1
                            ? `shell-hubs-${phone ? 'm' : 'd'}-${area.key}`
                            : undefined
                    "
                    :data-area="area.key"
                    @click="onRow($event, area)"
                >
                    <component
                        :is="ICONS[area.icon] ?? Settings"
                        class="size-[19px] shrink-0 transition-colors duration-200"
                        :class="
                            currentKey === area.key
                                ? 'text-primary'
                                : 'text-muted-foreground group-hover:text-foreground'
                        "
                        :stroke-width="1.8"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1 truncate">{{
                        area.title
                    }}</span>
                    <span
                        v-if="
                            area.key === 'today' &&
                            approvalCount > 0 &&
                            !isOpen(area)
                        "
                        class="flex h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-[11px] leading-none font-semibold text-destructive-foreground"
                        aria-hidden="true"
                        >{{ approvalCount > 99 ? '99+' : approvalCount }}</span
                    >
                    <ChevronDown
                        v-if="area.sections.length > 1"
                        class="size-4 shrink-0 text-muted-foreground transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                        :class="isOpen(area) ? 'rotate-0' : '-rotate-90'"
                        aria-hidden="true"
                    />
                </Link>
                <div
                    v-if="area.sections.length > 1"
                    :id="`shell-hubs-${phone ? 'm' : 'd'}-${area.key}`"
                    class="grid transition-[grid-template-rows,opacity] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                    :class="
                        isOpen(area)
                            ? 'grid-rows-[1fr] opacity-100'
                            : 'grid-rows-[0fr] opacity-0'
                    "
                    :inert="!isOpen(area) || undefined"
                    data-test="shell-hubs"
                >
                    <div class="min-h-0 overflow-hidden">
                        <ul
                            class="space-y-0.5 pt-1 pb-1.5 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                            :class="
                                isOpen(area)
                                    ? 'translate-y-0'
                                    : '-translate-y-1.5'
                            "
                        >
                            <li v-for="hub in area.sections" :key="hub.title">
                                <Link
                                    :href="hub.href"
                                    prefetch
                                    view-transition
                                    class="flex items-center gap-2 rounded-[10px] py-1 pr-3 pl-11 text-[13.5px] transition-colors duration-200 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="[
                                        phone ? 'min-h-10' : 'min-h-[30px]',
                                        currentKey === area.key &&
                                        currentHub === hub.title
                                            ? 'bg-foreground/[0.05] font-medium text-foreground dark:bg-white/[0.06]'
                                            : 'text-muted-foreground hover:bg-foreground/[0.04] hover:text-foreground',
                                    ]"
                                    :aria-current="
                                        currentKey === area.key &&
                                        currentHub === hub.title
                                            ? 'page'
                                            : undefined
                                    "
                                    @click="emit('picked')"
                                >
                                    <span class="min-w-0 flex-1 truncate">{{
                                        hub.title
                                    }}</span>
                                    <span
                                        v-if="
                                            hub.href === '/approvals' &&
                                            approvalCount > 0
                                        "
                                        class="flex h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-[11px] leading-none font-semibold text-destructive-foreground"
                                        aria-hidden="true"
                                        >{{
                                            approvalCount > 99
                                                ? '99+'
                                                : approvalCount
                                        }}</span
                                    >
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </template>
        </li>
    </ul>
</template>

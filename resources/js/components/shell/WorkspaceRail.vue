<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChevronUp,
    ChevronsUpDown,
    Inbox,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Search,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import IrisPanel from '@/components/agents/IrisPanel.vue';
import IrisSparkle from '@/components/agents/IrisSparkle.vue';
import InboxPanel from '@/components/shell/InboxPanel.vue';
import QuickSearch from '@/components/shell/QuickSearch.vue';
import ShellAccount from '@/components/shell/ShellAccount.vue';
import ShellNav from '@/components/shell/ShellNav.vue';
import ShiftReminder from '@/components/shell/ShiftReminder.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import UserMenuContent from '@/components/UserMenuContent.vue';
import WorkspaceBranchSwitcher from '@/components/workspace/WorkspaceBranchSwitcher.vue';
import { useApprovalCount } from '@/composables/useApprovalCount';
import { useInbox } from '@/composables/useInbox';
import { getInitials } from '@/composables/useInitials';
import { useIris } from '@/composables/useIris';

// Side panel option C (owner, 11 Dec 2026): a white rounded panel with the logo, a "Main menu" label and one row per
// department; the open row slides its hubs down, and each hub page carries its own page tabs. It folds to an icon column,
// and below 1024 px it is a drawer. The menu comes from the server (ShellMenu, built from the permission-filtered Clinic
// management rows), so a hub shows only for someone who may open its page.
defineProps<{ context?: 'clinic' | 'admin' }>();

const page = usePage();
const user = computed(() => page.props.auth.user!);
const workspace = computed(() => page.props.workspace);
const areas = computed(() => workspace.value?.shellMenu ?? []);
const mainAreas = computed(() =>
    areas.value.filter((area) => area.key !== 'settings'),
);
const settingsAreas = computed(() =>
    areas.value.filter((area) => area.key === 'settings'),
);
const branch = computed(() => page.props.branchContext?.active ?? null);
const { count: approvalCount, label: approvalLabel } = useApprovalCount();
// Iris (docs/agents/AI-CHATBOX-DESIGN.md section 0.8): above Settings in the panel, next to the profile button below 1024 px.
const irisEnabled = computed(() => page.props.iris?.enabled === true);
const { open: irisOpen, toggleIris } = useIris();
const quickSearchOpen = ref(false);
// Inbox (owner, 29 Dec 2026): under Search in the panel, beside Search in the phone header.
const { inbox, load: loadInbox } = useInbox();
const inboxOpen = ref(false);
const inboxLabel = computed(() =>
    inbox.needs.length ? `Inbox, ${inbox.needs.length} need you` : 'Inbox',
);
const inboxPages = computed(() => {
    const held = page.props.auth.permissions;

    return (
        [
            ['Memos', '/hr/memos?tab=my', 'hr.memos.read.own'],
            ['SOPs', '/hr/sops?tab=my', 'hr.sops.acknowledge.own'],
            ['Letters', '/hr/letters?tab=my', 'hr.records.view.own'],
        ] as const
    )
        .filter(([, , permission]) => held.includes(permission))
        .map(([label, href]): [string, string] => [label, href]);
});
let inboxTrigger: HTMLElement | null = null;
const toggleInbox = (event: MouseEvent) => {
    inboxTrigger = event.currentTarget as HTMLElement;
    inboxOpen.value = !inboxOpen.value;

    if (inboxOpen.value) {
        void loadInbox();
    }
};
const closeInbox = () => {
    // Back to the button, unless the click already moved the focus elsewhere.
    if (document.activeElement?.closest('[data-test="inbox-panel"]')) {
        inboxTrigger?.focus();
    }

    inboxOpen.value = false;
};
const accountOpen = ref(false);
const accountButton = ref<HTMLElement | null>(null);

const path = computed(() => page.url.split('?')[0]);
const linkActive = (href: string) => {
    const [linkPath, query] = href.split('?', 2);

    if (path.value !== linkPath && !path.value.startsWith(`${linkPath}/`)) {
        return false;
    }

    const currentQuery = new URLSearchParams(page.url.split('?', 2)[1] ?? '');

    return [...new URLSearchParams(query)].every(
        ([key, value]) => currentQuery.get(key) === value,
    );
};
// Use the longest matching menu link; visit billing also belongs to the visible Billing area.
// CL3 (Daniel, 28 Nov): a visit's own page, its edit page and its triage page (/visits/{n}, /visits/{n}/edit,
// /visits/{n}/triage) belong to the area holding the Registration board, so the rail no longer falls back to Home there.
const VISIT_FRONT_DESK_PAGE = /^\/visits\/[^/]+(?:\/(?:edit|triage))?\/?$/;
const registrationAreaKey = computed(
    () =>
        areas.value.find((area) =>
            area.sections.some((section) =>
                section.links.some(
                    (link) => link.href.split('?')[0] === '/registration',
                ),
            ),
        )?.key ?? null,
);
// The consultation page belongs to the Consultation row (owner, 21 Dec 2026: the side panel shows on it).
const queueAreaKey = computed(
    () =>
        areas.value.find((area) =>
            area.sections.some((section) =>
                section.links.some(
                    (link) => link.href.split('?')[0] === '/queue',
                ),
            ),
        )?.key ?? null,
);
const current = computed(() => {
    const visitEncounter = /^\/visits\/[^/]+\/encounter\/?$/.test(path.value);
    const visitBilling = /^\/visits\/[^/]+\/billing(?:\/|$)/.test(path.value);
    const visitFrontDesk = VISIT_FRONT_DESK_PAGE.test(path.value);

    // My profile opens from the name, so no menu row lights.
    if (path.value.startsWith('/settings/')) {
        return { key: 'account', hub: null };
    }

    let best: { key: string; hub: string | null; length: number } = {
        key:
            visitBilling && areas.value.some((area) => area.key === 'billing')
                ? 'billing'
                : visitFrontDesk && registrationAreaKey.value
                  ? registrationAreaKey.value
                  : visitEncounter && queueAreaKey.value
                    ? queueAreaKey.value
                    : 'today',
        hub: null,
        length: 0,
    };

    for (const area of areas.value) {
        for (const section of area.sections) {
            for (const href of [
                ...section.links.map((link) => link.href),
                ...section.match,
            ]) {
                if (linkActive(href) && href.length > best.length) {
                    best = {
                        key: area.key,
                        hub: section.title,
                        length: href.length,
                    };
                }
            }
        }
    }

    return best;
});
const currentKey = computed(() => current.value.key);
const currentHub = computed(() => current.value.hub);

// ---- desktop panel: the current department's hubs are open; a click on another department opens it at once ----
const openKey = ref<string | null>(currentKey.value);
watch(currentKey, (key) => {
    openKey.value = key;
});

const collapseKey = computed(() => `kpone.shell.collapsed:${user.value.id}`);
const collapsed = ref(false);
// The page content shifts right by the panel and its 12 px margins (ClinicLayout and AdminLayout read --shell-offset).
const emitOffset = () => {
    document.documentElement.style.setProperty(
        '--shell-offset',
        collapsed.value ? '88px' : '248px',
    );
};
const loadCollapsed = () => {
    try {
        collapsed.value =
            window.localStorage.getItem(collapseKey.value) === '1';
    } catch {
        collapsed.value = false;
    }

    emitOffset();
};
const toggleCollapsed = () => {
    collapsed.value = !collapsed.value;

    try {
        window.localStorage.setItem(
            collapseKey.value,
            collapsed.value ? '1' : '0',
        );
    } catch {
        // the choice just is not remembered
    }

    emitOffset();
};
// Read before the first paint (there is no server rendering), so a folded panel does not slide shut on every page load.
loadCollapsed();
watch(collapseKey, loadCollapsed);
// The account rows close on every page visit, like a menu.
watch(
    () => page.url,
    () => {
        accountOpen.value = false;
        inboxOpen.value = false;
    },
);

onBeforeUnmount(() =>
    document.documentElement.style.removeProperty('--shell-offset'),
);

// ---- drawer below 1024 px ----
const drawerOpen = ref(false);
const drawerKey = ref<string | null>(null);
const openDrawer = () => {
    drawerKey.value = currentKey.value;
    drawerOpen.value = true;
};
const closeDrawer = () => {
    drawerOpen.value = false;
};
</script>

<template>
    <!-- Desktop panel -->
    <TooltipProvider :delay-duration="150">
        <aside
            class="fixed top-3 bottom-3 left-3 z-40 hidden flex-col overflow-hidden rounded-[22px] bg-card py-3 shadow-[0_1px_2px_rgb(0_0_0/0.04),0_8px_28px_rgb(0_0_0/0.06)] ring-1 ring-black/[0.05] transition-[width] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none lg:flex dark:shadow-none dark:ring-white/10"
            :class="collapsed ? 'w-16' : 'w-[224px]'"
            aria-label="Main menu"
            data-test="shell-rail"
        >
            <div
                class="flex items-center gap-2 pb-2"
                :class="collapsed ? 'flex-col px-2' : 'px-4'"
            >
                <Link
                    :href="workspace?.defaultUrl ?? '/workspace'"
                    class="flex min-w-0 items-center gap-2.5 rounded-[10px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    aria-label="Open KPJaya Main Menu"
                >
                    <img
                        src="/kp-mark.png"
                        alt="Klinik Putrijaya"
                        class="size-9 shrink-0 object-contain"
                    />
                </Link>
                <div v-if="!collapsed" class="min-w-0 flex-1">
                    <span
                        class="block truncate text-[17px] leading-5 font-bold tracking-tight text-foreground"
                        >KPJaya</span
                    >
                    <WorkspaceBranchSwitcher text />
                </div>
                <Tooltip>
                    <TooltipTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            class="shrink-0 rounded-full text-muted-foreground"
                            :aria-label="
                                collapsed
                                    ? 'Expand the menu'
                                    : 'Collapse the menu'
                            "
                            :aria-pressed="collapsed"
                            data-test="shell-collapse"
                            @click="toggleCollapsed"
                        >
                            <component
                                :is="collapsed ? PanelLeftOpen : PanelLeftClose"
                                class="size-4"
                            />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent side="right" class="text-[12.5px]">
                        {{
                            collapsed ? 'Expand the menu' : 'Collapse the menu'
                        }}
                    </TooltipContent>
                </Tooltip>
            </div>
            <div :class="collapsed ? 'px-3' : 'px-3'">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="flex h-9 w-full items-center gap-3 rounded-full bg-foreground/[0.04] text-[13.5px] text-muted-foreground transition-colors hover:bg-foreground/[0.07] hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:bg-white/[0.06]"
                            :class="collapsed ? 'justify-center' : 'px-3'"
                            aria-label="Search pages"
                            aria-haspopup="dialog"
                            aria-keyshortcuts="Control+K Meta+K"
                            data-test="quick-search-rail"
                            @click="quickSearchOpen = true"
                        >
                            <Search class="size-4 shrink-0" />
                            <template v-if="!collapsed">
                                <span class="flex-1 text-left">Search</span>
                                <kbd class="text-xs opacity-70">Ctrl K</kbd>
                            </template>
                        </button>
                    </TooltipTrigger>
                    <TooltipContent side="right" class="text-[12.5px]"
                        >Search pages · Ctrl K</TooltipContent
                    >
                </Tooltip>
            </div>
            <div class="px-3 pt-2">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="relative flex min-h-9 w-full items-center gap-3 rounded-[13px] text-[14px] transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="[
                                collapsed
                                    ? 'mx-auto size-9 justify-center'
                                    : 'px-3',
                                inboxOpen
                                    ? 'bg-[#eaf2fe] font-semibold text-[#0b4ea2] dark:bg-primary/25 dark:text-[#a9ccff]'
                                    : 'text-foreground/85 hover:bg-foreground/[0.05]',
                            ]"
                            :aria-label="inboxLabel"
                            aria-haspopup="dialog"
                            :aria-expanded="inboxOpen"
                            data-inbox-trigger="rail"
                            @click="toggleInbox"
                        >
                            <Inbox
                                class="size-[19px] shrink-0"
                                :stroke-width="1.7"
                            />
                            <span v-if="!collapsed" class="flex-1 text-left"
                                >Inbox</span
                            >
                            <span
                                v-if="inbox.needs.length"
                                class="flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-xs leading-none font-semibold text-primary-foreground"
                                :class="
                                    collapsed
                                        ? 'absolute -top-1 -right-1.5 ring-2 ring-card'
                                        : ''
                                "
                                aria-hidden="true"
                                >{{ inbox.needs.length }}</span
                            >
                        </button>
                    </TooltipTrigger>
                    <TooltipContent side="right" class="text-[12.5px]"
                        >Inbox</TooltipContent
                    >
                </Tooltip>
            </div>
            <p
                v-if="!collapsed"
                class="px-6 pt-3 pb-1 text-[12px] font-medium text-muted-foreground"
            >
                Main menu
            </p>
            <nav
                class="min-h-0 flex-1 overflow-y-auto px-3"
                :class="collapsed ? 'pt-3' : ''"
                aria-label="Departments"
            >
                <ShellNav
                    :areas="mainAreas"
                    :current-key="currentKey"
                    :current-hub="currentHub"
                    :open-key="openKey"
                    :collapsed="collapsed"
                    :approval-count="approvalCount"
                    @open="(key) => (openKey = key)"
                />
            </nav>
            <div class="space-y-0.5 px-3 pt-2">
                <Tooltip v-if="irisEnabled">
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="flex min-h-9 w-full items-center gap-3 rounded-[13px] text-[14px] text-foreground/85 transition-colors hover:bg-foreground/[0.05] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                collapsed
                                    ? 'mx-auto size-9 justify-center'
                                    : 'px-3'
                            "
                            aria-label="Iris, AI helper"
                            aria-haspopup="dialog"
                            :aria-expanded="irisOpen"
                            data-iris-trigger="rail"
                            @click="toggleIris"
                        >
                            <IrisSparkle :size="19" />
                            <template v-if="!collapsed">
                                <span class="flex-1 text-left">Iris</span>
                                <span
                                    class="rounded-full border border-current/30 px-1.5 text-xs font-semibold text-muted-foreground"
                                    >AI</span
                                >
                            </template>
                        </button>
                    </TooltipTrigger>
                    <TooltipContent
                        side="right"
                        class="flex items-center gap-2 text-[12.5px]"
                    >
                        Iris
                        <kbd class="text-xs opacity-70">⌘J</kbd>
                    </TooltipContent>
                </Tooltip>
                <ShellNav
                    v-if="settingsAreas.length > 0"
                    :areas="settingsAreas"
                    :current-key="currentKey"
                    :current-hub="currentHub"
                    :open-key="openKey"
                    :collapsed="collapsed"
                    :approval-count="approvalCount"
                    @open="(key) => (openKey = key)"
                />
            </div>
            <div class="mx-3 mt-2 space-y-1.5 border-t border-border/60 pt-2">
                <Tooltip v-if="collapsed && branch">
                    <TooltipTrigger as-child>
                        <span
                            class="mx-auto flex h-7 w-11 items-center justify-center rounded-lg bg-info-wash text-[12.5px] font-semibold tracking-wide text-info"
                            role="img"
                            :aria-label="`Active branch: ${branch.name}`"
                            data-test="rail-branch"
                            tabindex="0"
                            >{{ branch.code.slice(0, 3).toUpperCase() }}</span
                        >
                    </TooltipTrigger>
                    <TooltipContent side="right" class="text-[12.5px]">
                        {{ branch.name }}
                    </TooltipContent>
                </Tooltip>
                <!-- NAV-3 option C (owner, 15 Dec 2026): the account rows slide open inside the panel, above the name. -->
                <template v-if="!collapsed">
                    <ShellAccount
                        :open="accountOpen"
                        :anchor="accountButton"
                        @picked="accountOpen = false"
                    />
                    <button
                        ref="accountButton"
                        aria-controls="shell-account-rows"
                        :aria-expanded="accountOpen"
                        data-test="shell-account-toggle"
                        @click="accountOpen = !accountOpen"
                        type="button"
                        class="relative flex w-full items-center gap-2.5 rounded-[14px] p-1.5 text-left transition-colors hover:bg-foreground/[0.05] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="collapsed ? 'justify-center' : ''"
                        :aria-label="
                            approvalCount > 0
                                ? `Open user menu, ${approvalLabel}`
                                : 'Open user menu'
                        "
                    >
                        <span class="relative shrink-0">
                            <Avatar class="size-8">
                                <AvatarFallback
                                    class="bg-muted text-xs font-semibold"
                                >
                                    {{ getInitials(user.name) }}
                                </AvatarFallback>
                            </Avatar>
                            <span
                                v-if="approvalCount > 0"
                                data-test="approvals-pill"
                                class="absolute -top-1 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-xs leading-none font-semibold text-destructive-foreground ring-2 ring-card"
                                aria-hidden="true"
                                >{{
                                    approvalCount > 99 ? '99+' : approvalCount
                                }}</span
                            >
                        </span>
                        <template v-if="!collapsed">
                            <span
                                class="min-w-0 flex-1 truncate text-[13.5px] font-medium text-foreground"
                                >{{ user.name }}</span
                            >
                            <ChevronUp
                                class="size-4 shrink-0 text-muted-foreground transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                                :class="accountOpen ? 'rotate-0' : 'rotate-180'"
                                aria-hidden="true"
                            />
                        </template>
                    </button>
                </template>
                <DropdownMenu v-else>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="relative flex w-full items-center gap-2.5 rounded-[14px] p-1.5 text-left transition-colors hover:bg-foreground/[0.05] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="collapsed ? 'justify-center' : ''"
                            :aria-label="
                                approvalCount > 0
                                    ? `Open user menu, ${approvalLabel}`
                                    : 'Open user menu'
                            "
                        >
                            <span class="relative shrink-0">
                                <Avatar class="size-8">
                                    <AvatarFallback
                                        class="bg-muted text-xs font-semibold"
                                    >
                                        {{ getInitials(user.name) }}
                                    </AvatarFallback>
                                </Avatar>
                                <span
                                    v-if="approvalCount > 0"
                                    data-test="approvals-pill"
                                    class="absolute -top-1 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-xs leading-none font-semibold text-destructive-foreground ring-2 ring-card"
                                    aria-hidden="true"
                                    >{{
                                        approvalCount > 99
                                            ? '99+'
                                            : approvalCount
                                    }}</span
                                >
                            </span>
                            <template v-if="!collapsed">
                                <span
                                    class="min-w-0 flex-1 truncate text-[13.5px] font-medium text-foreground"
                                    >{{ user.name }}</span
                                >
                                <ChevronsUpDown
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </template>
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        side="right"
                        class="w-64 rounded-[20px] p-2"
                    >
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </aside>
    </TooltipProvider>

    <InboxPanel
        v-if="inboxOpen"
        :needs="inbox.needs"
        :earlier="inbox.earlier"
        :loaded="inbox.loaded"
        :failed="inbox.failed"
        :collapsed="collapsed"
        :pages="inboxPages"
        @close="closeInbox"
        @changed="loadInbox"
    />
    <ShiftReminder :shift="inbox.shift" />

    <!-- Phone and tablet: header with the drawer -->
    <header
        class="sticky top-0 z-40 flex h-14 items-center gap-2 border-b bg-background/95 px-3 backdrop-blur lg:hidden"
    >
        <Button
            variant="ghost"
            size="icon"
            aria-label="Open navigation"
            @click="openDrawer"
        >
            <Menu class="size-5" />
        </Button>
        <Link
            :href="workspace?.defaultUrl ?? '/workspace'"
            class="mx-auto flex items-center gap-2 rounded-[10px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            aria-label="Open KPJaya Main Menu"
        >
            <img
                src="/kp-mark.png"
                alt="Klinik Putrijaya"
                class="size-8 object-contain"
            />
        </Link>
        <WorkspaceBranchSwitcher />
        <Button
            variant="ghost"
            size="icon"
            class="relative size-11 shrink-0 rounded-full"
            :aria-label="inboxLabel"
            aria-haspopup="dialog"
            :aria-expanded="inboxOpen"
            data-inbox-trigger="bar"
            @click="toggleInbox"
        >
            <Inbox class="size-5" />
            <span
                v-if="inbox.needs.length"
                class="absolute top-0.5 right-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-primary px-1 text-xs leading-none font-semibold text-primary-foreground"
                aria-hidden="true"
                >{{ inbox.needs.length }}</span
            >
        </Button>
        <Button
            variant="ghost"
            size="icon"
            class="size-11 shrink-0 rounded-full"
            aria-label="Search pages"
            aria-haspopup="dialog"
            data-test="quick-search-bar"
            @click="quickSearchOpen = true"
        >
            <Search class="size-5" />
        </Button>
        <button
            v-if="irisEnabled"
            type="button"
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#4d94ff]/15 to-[#e05bd8]/15 shadow-[inset_0_0_0_1px_rgb(139_108_255_/_0.45)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            aria-label="Iris, AI helper"
            aria-haspopup="dialog"
            :aria-expanded="irisOpen"
            data-iris-trigger="bar"
            @click="toggleIris"
        >
            <IrisSparkle :size="22" />
        </button>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon"
                    class="relative rounded-full"
                    :aria-label="
                        approvalCount > 0
                            ? `Open user menu, ${approvalLabel}`
                            : 'Open user menu'
                    "
                >
                    <Avatar class="size-9">
                        <AvatarFallback class="bg-muted text-xs font-semibold">
                            {{ getInitials(user.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <span
                        v-if="approvalCount > 0"
                        class="absolute -top-0.5 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-xs leading-none font-semibold text-destructive-foreground ring-2 ring-background"
                        aria-hidden="true"
                        >{{ approvalCount > 99 ? '99+' : approvalCount }}</span
                    >
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-60 p-1.5">
                <UserMenuContent :user="user" />
            </DropdownMenuContent>
        </DropdownMenu>
    </header>
    <Sheet
        :open="drawerOpen"
        @update:open="(v: boolean) => (v ? openDrawer() : closeDrawer())"
    >
        <SheetContent
            side="left"
            class="w-80 max-w-full gap-0 overflow-hidden p-4"
        >
            <SheetHeader class="p-0 pr-12">
                <SheetTitle class="flex items-center gap-2.5">
                    <img
                        src="/kp-mark.png"
                        alt=""
                        class="size-8 object-contain"
                    />
                    <span class="text-[17px] font-bold tracking-tight"
                        >KPJaya</span
                    >
                </SheetTitle>
            </SheetHeader>
            <p
                class="px-3 pt-5 pb-1.5 text-[12px] font-medium text-muted-foreground"
            >
                Main menu
            </p>
            <nav
                class="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto"
                aria-label="Mobile navigation"
            >
                <ShellNav
                    :areas="areas"
                    :current-key="currentKey"
                    :current-hub="currentHub"
                    :open-key="drawerKey"
                    :approval-count="approvalCount"
                    phone
                    @open="(key) => (drawerKey = key)"
                    @picked="closeDrawer"
                />
            </nav>
        </SheetContent>
    </Sheet>
    <IrisPanel />
    <QuickSearch
        v-model:open="quickSearchOpen"
        :areas="areas"
        :account-links="workspace?.accountMenu?.links ?? []"
        :patient-search="workspace?.navigation?.patientRecords === true"
        :billing-search="workspace?.navigation?.billingSearch === true"
    />
</template>

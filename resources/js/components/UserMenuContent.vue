<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Building2, Clock, LogOut, Settings, ShieldCheck } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { useClockShortcut } from '@/composables/useClockShortcut';
import { retireAuthenticationHistoryForLogout } from '@/lib/inertia-auth-history-boundary';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

const handleLogout = () => {
    retireAuthenticationHistoryForLogout(router);
    router.flushAll();
};

defineProps<Props>();
const page = usePage();
// DS-12: the account menu facts from the server (the clock row; the own-page links now live in the side panel).
const accountMenu = computed(() => page.props.workspace?.accountMenu);
// Classic only (CO-1, 19 Nov 2026): the Clock in row is the same on every page except Me home, whose big Clock in button
// is the one Clock in there (owner, 18 Nov 2026: one Clock in on Me home).
const {
    load: loadClock,
    press: pressClock,
    label: clockLabel,
    visible: clockVisible,
} = useClockShortcut();
// The row is gone once the menu closes, so pass the menu's own button (still open while the row is selected); focus goes
// back to it after the photo dialog closes, instead of to the page.
const pressClockAfterMenu = () =>
    pressClock(
        document.querySelector<HTMLElement>(
            '[aria-haspopup="menu"][aria-expanded="true"]',
        ),
    );
const onMeHome = computed(() => /^\/spaces\/me(?:[/?#]|$)/.test(page.url));
onMounted(() => {
    if (accountMenu.value?.clock && !onMeHome.value) {
        void loadClock();
    }
});
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <!-- NAV-3 (owner, 15 Dec 2026, option A): the own pages (My day, Approvals, the HR "My" pages) are in the side panel,
         so the menu keeps only what the panel does not have. The server list still feeds the approvals count and quick search. -->
    <template v-if="accountMenu?.clock && clockVisible && !onMeHome">
        <DropdownMenuItem
            class="my-1 cursor-pointer justify-center rounded-full bg-primary py-2 font-medium text-primary-foreground focus:bg-primary/90 focus:text-primary-foreground max-lg:min-h-11"
            data-test="clock-shortcut-row"
            @select="pressClockAfterMenu"
        >
            <Clock class="mr-2 h-4 w-4 text-primary-foreground" />{{
                clockLabel
            }}
        </DropdownMenuItem>
        <DropdownMenuSeparator />
    </template>
    <template v-if="page.props.workspace?.navigation.clinicManagement">
        <DropdownMenuGroup>
            <DropdownMenuItem :as-child="true" class="max-lg:min-h-11">
                <Link
                    class="block w-full cursor-pointer"
                    href="/clinic-management"
                >
                    <Building2 class="mr-2 h-4 w-4" />Clinic Management
                </Link>
            </DropdownMenuItem>
        </DropdownMenuGroup>
        <DropdownMenuSeparator />
    </template>
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true" class="max-lg:min-h-11">
            <Link class="block w-full cursor-pointer" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                My profile
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true" class="max-lg:min-h-11">
            <Link class="block w-full cursor-pointer" href="/settings/security">
                <ShieldCheck class="mr-2 h-4 w-4" />
                Security
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true" class="max-lg:min-h-11">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @start="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Sign out
        </Link>
    </DropdownMenuItem>
</template>

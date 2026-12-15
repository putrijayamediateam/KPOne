<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Building2, Clock, LogOut, Settings, ShieldCheck } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import { useClockShortcut } from '@/composables/useClockShortcut';
import { retireAuthenticationHistoryForLogout } from '@/lib/inertia-auth-history-boundary';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

// NAV-3 option C (owner, 15 Dec 2026): the account rows open inside the side panel, above the name, with the same slide
// as the departments. Same rows as the account menu (UserMenuContent): Clock in, Clinic Management, My profile, Security
// and Sign out; the own pages are in the panel itself.
const props = defineProps<{ open: boolean; anchor?: HTMLElement | null }>();
const emit = defineEmits<{ picked: [] }>();

const page = usePage();
const accountMenu = computed(() => page.props.workspace?.accountMenu);
const onMeHome = computed(() => /^\/spaces\/me(?:[/?#]|$)/.test(page.url));
const {
    load: loadClock,
    press: pressClock,
    label: clockLabel,
    visible: clockVisible,
} = useClockShortcut();
const showClock = computed(
    () =>
        Boolean(accountMenu.value?.clock) &&
        clockVisible.value &&
        !onMeHome.value,
);
onMounted(() => {
    if (accountMenu.value?.clock && !onMeHome.value) {
        void loadClock();
    }
});
const onClock = () => {
    emit('picked');
    pressClock(props.anchor ?? null);
};
const handleLogout = () => {
    retireAuthenticationHistoryForLogout(router);
    router.flushAll();
};
const row =
    'flex min-h-9 w-full items-center gap-3 rounded-[12px] px-3 text-[13.5px] text-foreground transition-colors hover:bg-foreground/[0.05] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:hover:bg-white/[0.06]';
</script>

<template>
    <div
        id="shell-account-rows"
        class="grid transition-[grid-template-rows,opacity] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
        :class="
            open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'
        "
        :inert="!open || undefined"
        data-test="shell-account"
    >
        <div class="min-h-0 overflow-hidden">
            <ul
                class="space-y-0.5 pb-1.5 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                :class="open ? 'translate-y-0' : 'translate-y-1.5'"
            >
                <li v-if="showClock">
                    <button
                        type="button"
                        :class="row"
                        data-test="clock-shortcut-row"
                        @click="onClock"
                    >
                        <Clock
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />{{ clockLabel }}
                    </button>
                </li>
                <li v-if="page.props.workspace?.navigation.clinicManagement">
                    <Link
                        href="/clinic-management"
                        :class="row"
                        @click="emit('picked')"
                    >
                        <Building2
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />Clinic Management
                    </Link>
                </li>
                <li>
                    <Link :href="edit()" :class="row" @click="emit('picked')">
                        <Settings
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />My profile
                    </Link>
                </li>
                <li>
                    <Link
                        href="/settings/security"
                        :class="row"
                        @click="emit('picked')"
                    >
                        <ShieldCheck
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />Security
                    </Link>
                </li>
                <li>
                    <Link
                        :href="logout()"
                        as="button"
                        :class="row"
                        data-test="logout-button"
                        @start="handleLogout"
                    >
                        <LogOut
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />Sign out
                    </Link>
                </li>
            </ul>
        </div>
    </div>
</template>

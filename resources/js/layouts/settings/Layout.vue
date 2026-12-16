<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { PageFrame } from '@/components/ui/page-frame';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

/**
 * Page review (owner, 8 Dec 2026), Your settings hub option B: one title, one sliding pill bar for Profile, Security
 * and Appearance (each keeps its own address), the form on the left and a blue "signed in as" card on the right.
 */
const tabs = [
    { title: 'Profile', href: editProfile() },
    { title: 'Security', href: editSecurity() },
    { title: 'Appearance', href: editAppearance() },
];

const { isCurrentOrParentUrl } = useCurrentUrl();

const page = usePage();
const user = computed(() => page.props.auth.user);
const initials = computed(() =>
    (user.value?.name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join(''),
);
const place = computed(() =>
    [user.value?.organisation?.name, page.props.branchContext?.active?.name]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <PageFrame width="default">
        <header class="min-w-0 space-y-1">
            <h2
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                Your settings
            </h2>
            <p class="text-[13px] text-muted-foreground">
                Your own sign-in details and how KPJaya looks for you.
            </p>
        </header>

        <nav
            aria-label="Your settings"
            class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            data-testid="settings-tabs"
        >
            <SlidingPill remember="settings-hub" />
            <Link
                v-for="tab in tabs"
                :key="toUrl(tab.href)"
                :href="tab.href"
                prefetch
                :aria-current="
                    isCurrentOrParentUrl(tab.href) ? 'page' : undefined
                "
                class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                :class="
                    isCurrentOrParentUrl(tab.href)
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ tab.title }}</Link
            >
        </nav>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
            <section
                class="min-w-0 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <slot />
            </section>

            <aside
                v-if="user"
                class="flex min-w-0 flex-col gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
                aria-label="Signed in as"
                data-testid="settings-signed-in"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-card/80 text-[15px] font-semibold text-primary"
                        aria-hidden="true"
                        >{{ initials }}</span
                    >
                    <div class="min-w-0">
                        <p class="truncate text-[16px] font-semibold">
                            {{ user.name }}
                        </p>
                        <p
                            class="truncate text-[13px] text-muted-foreground"
                            :title="user.email"
                        >
                            {{ user.email }}
                        </p>
                    </div>
                </div>
                <div v-if="place">
                    <p class="text-[13px] text-muted-foreground">
                        Signed in at
                    </p>
                    <p class="text-sm font-medium">{{ place }}</p>
                </div>
                <p class="text-[13px] text-muted-foreground">
                    Your name shows on the work you record. Your email is how
                    you sign in.
                </p>
            </aside>
        </div>
    </PageFrame>
</template>

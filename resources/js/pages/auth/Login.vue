<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Sign in',
        description: 'Use your KPJaya staff account.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    googleEnabled: boolean;
}>();

const page = usePage();
const googleError = computed(
    () => page.props.errors?.google as string | undefined,
);
</script>

<template>
    <Head title="Staff sign in" />

    <div
        v-if="status"
        role="status"
        class="rounded-xl bg-success-wash px-3 py-2.5 text-sm font-medium text-success"
    >
        {{ status }}
    </div>

    <InputError :message="googleError" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autofocus
                    autocomplete="email"
                    inputmode="email"
                    class="h-11"
                    placeholder="Your work email"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between gap-3">
                    <Label for="password">Password</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="-my-3 inline-flex min-h-11 items-center text-sm sm:my-0 sm:min-h-0"
                    >
                        Forgot password?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    class="h-11"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <!-- 44 px tap area on phones; the negative margin keeps the row's spacing. -->
                <Label
                    for="remember"
                    class="-my-3 flex min-h-11 w-full cursor-pointer items-center space-x-3 sm:my-0 sm:min-h-0 sm:w-auto"
                >
                    <Checkbox id="remember" name="remember" />
                    <span>Remember me</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="mt-1 h-11 w-full"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Sign in
            </Button>
        </div>
    </Form>

    <!-- Page review (owner, 9 Dec 2026): Google shows only when it is set up on this server. -->
    <div v-if="googleEnabled" class="relative">
        <div class="absolute inset-0 flex items-center">
            <span class="w-full border-t" />
        </div>
        <div class="relative flex justify-center">
            <span class="bg-card px-3 text-[12.5px] text-muted-foreground"
                >or continue with</span
            >
        </div>
    </div>
    <a
        v-if="googleEnabled"
        href="/auth/google/redirect"
        class="flex h-11 w-full cursor-pointer items-center justify-center gap-3 rounded-full bg-muted text-sm font-medium text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
    >
        <span
            class="grid size-5 place-items-center rounded-full bg-[conic-gradient(from_-45deg,#4285f4_0_25%,#34a853_0_50%,#fbbc05_0_75%,#ea4335_0)] text-[9px] font-bold text-white"
            >G</span
        >
        Continue with Google
    </a>
    <div
        class="rounded-[14px] bg-muted/60 px-3.5 py-3 text-[12.5px] leading-5"
        data-test="no-account-note"
    >
        <p class="font-semibold">No account? Ask your administrator.</p>
        <p class="text-muted-foreground">
            Only existing, active staff accounts can sign in, with a password or
            with Google. There is no sign-up.
        </p>
    </div>
    <p class="text-center text-[12.5px] leading-5 text-muted-foreground">
        KPJaya access is limited to authorised Klinik Putrijaya staff.
    </p>
</template>

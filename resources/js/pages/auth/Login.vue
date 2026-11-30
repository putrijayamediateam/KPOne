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
        title: 'Welcome to KPOne',
        description: 'Sign in to continue to your Klinik Putrijaya workspace.',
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
                    placeholder="name@kliniputrajaya.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between gap-3">
                    <Label for="password">Password</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm"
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
                <Label for="remember" class="flex items-center space-x-3">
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

    <div class="relative">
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
        href="/auth/google/redirect"
        :aria-disabled="!googleEnabled"
        :class="[
            'flex h-11 w-full cursor-pointer items-center justify-center gap-3 rounded-full bg-muted text-sm font-medium text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
            !googleEnabled &&
                'pointer-events-none cursor-not-allowed opacity-50',
        ]"
    >
        <span
            class="grid size-5 place-items-center rounded-full bg-[conic-gradient(from_-45deg,#4285f4_0_25%,#34a853_0_50%,#fbbc05_0_75%,#ea4335_0)] text-[9px] font-bold text-white"
            >G</span
        >
        Continue with Google
    </a>
    <p
        v-if="!googleEnabled"
        class="text-center text-[12.5px] text-muted-foreground"
    >
        Google sign-in is ready for configuration.
    </p>
    <div
        class="rounded-[14px] bg-muted/60 px-3.5 py-3 text-[12.5px] leading-5"
        data-test="no-account-note"
    >
        <p class="font-semibold">No account? Ask your administrator.</p>
        <p class="text-muted-foreground">
            There is no self-registration. Google only signs in an existing,
            active staff account; an unknown Google account never creates one.
        </p>
    </div>
    <p class="text-center text-[12.5px] leading-5 text-muted-foreground">
        KPOne access is limited to authorised Klinik Putrijaya staff.
    </p>
</template>

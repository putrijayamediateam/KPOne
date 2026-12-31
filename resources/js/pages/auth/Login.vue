<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import GoogleMark from '@/components/GoogleMark.vue';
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

    <div
        v-if="googleError"
        role="alert"
        class="rounded-xl bg-destructive/10 px-3 py-2.5 text-sm font-medium text-destructive"
    >
        {{ googleError }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-4"
    >
        <div class="grid gap-4">
            <div class="grid gap-1.5">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    :aria-invalid="Boolean(errors.email)"
                    required
                    autofocus
                    autocomplete="email"
                    inputmode="email"
                    class="h-12"
                    placeholder="Your work email"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-1.5">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    :aria-invalid="Boolean(errors.password)"
                    required
                    autocomplete="current-password"
                    class="h-12"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <!-- 44 px tap area on phones; the negative margin keeps the row's spacing. -->
                <Label
                    for="remember"
                    class="-my-3 flex min-h-11 cursor-pointer items-center space-x-3 text-[15px] sm:my-0"
                >
                    <Checkbox id="remember" name="remember" />
                    <span>Remember me</span>
                </Label>
                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    class="-my-3 inline-flex min-h-11 items-center text-[15px] font-medium text-link! no-underline! hover:underline! sm:my-0"
                >
                    Forgot password?
                </TextLink>
            </div>

            <Button
                type="submit"
                class="group h-12 w-full gap-0 text-base font-semibold"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" class="size-5" />
                <template v-else>
                    Sign in
                    <ArrowRight
                        aria-hidden="true"
                        class="ml-0 w-0 opacity-0 transition-all group-hover:ml-2 group-hover:w-5 group-hover:opacity-100 motion-reduce:transition-none"
                    />
                </template>
            </Button>
        </div>
    </Form>

    <!-- Google shows only when it is set up on this server (owner, 9 Dec 2026). -->
    <template v-if="googleEnabled">
        <div
            class="flex items-center gap-3 text-[13px] text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border"
        >
            or
        </div>
        <a
            href="/auth/google/redirect"
            class="flex h-12 w-full items-center justify-center gap-2.5 rounded-full border border-input bg-card text-base font-semibold hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <GoogleMark class="size-[19px]" />
            Continue with Google
        </a>
    </template>
    <p class="text-center text-[13.5px] text-muted-foreground">
        No account? Ask your administrator.
    </p>
</template>

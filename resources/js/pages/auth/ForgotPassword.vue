<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Forgot password',
    },
});

const props = defineProps<{
    status?: string;
}>();

watchEffect(() =>
    setLayoutProps({
        title: props.status ? 'Check your email' : 'Forgot password',
    }),
);
</script>

<template>
    <Head title="Forgot password" />

    <div
        v-if="status"
        role="status"
        class="rounded-xl bg-success-wash px-3 py-2.5 text-sm font-medium text-success"
    >
        {{ status }}
    </div>

    <Form
        v-if="!status"
        v-bind="email.form()"
        v-slot="{ errors, processing }"
        class="grid gap-4"
    >
        <div class="grid gap-1.5">
            <Label for="email">Email address</Label>
            <Input
                id="email"
                type="email"
                name="email"
                :aria-invalid="Boolean(errors.email)"
                required
                autocomplete="email"
                autofocus
                class="h-12"
                placeholder="Your work email"
            />
            <InputError :message="errors.email" />
        </div>

        <Button
            class="h-12 w-full text-base font-semibold"
            :disabled="processing"
            data-test="email-password-reset-link-button"
        >
            <Spinner v-if="processing" />
            Send reset link
        </Button>
    </Form>

    <div class="text-center">
        <TextLink
            :href="login()"
            class="inline-flex min-h-11 items-center text-[15px] font-medium text-link! no-underline! hover:underline!"
            >Back to sign in</TextLink
        >
    </div>
</template>

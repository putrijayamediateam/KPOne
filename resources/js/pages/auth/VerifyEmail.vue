<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { retireAuthenticationHistoryForLogout } from '@/lib/inertia-auth-history-boundary';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

const handleLogout = () => {
    retireAuthenticationHistoryForLogout(router);
    router.flushAll();
};

defineOptions({
    layout: {
        title: 'Email verification',
        description:
            'Open the link we emailed you to confirm your email address.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Email verification" />

    <div
        v-if="status === 'verification-link-sent'"
        role="status"
        class="rounded-xl bg-success-wash px-3 py-2.5 text-sm font-medium text-success"
    >
        A new link has been sent to your email address.
    </div>

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            Resend verification email
        </Button>

        <TextLink
            :href="logout()"
            as="button"
            class="mx-auto -my-3 flex min-h-11 items-center text-sm sm:my-0 sm:block sm:min-h-0"
            @start="handleLogout"
        >
            Sign out
        </TextLink>
    </Form>
</template>

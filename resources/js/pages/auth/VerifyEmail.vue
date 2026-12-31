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
        title: 'Confirm your email',
        description: 'Open the link we sent to your work email.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Confirm your email" />

    <div
        v-if="status === 'verification-link-sent'"
        role="status"
        class="rounded-xl bg-success-wash px-3 py-2.5 text-sm font-medium text-success"
    >
        A new link has been sent to your email address.
    </div>

    <Form
        v-bind="send.form()"
        class="grid gap-2 text-center"
        v-slot="{ processing }"
    >
        <Button
            :disabled="processing"
            class="h-12 w-full text-base font-semibold"
        >
            <Spinner v-if="processing" />
            Send the email again
        </Button>

        <TextLink
            :href="logout()"
            as="button"
            class="mx-auto flex min-h-11 items-center text-[15px] font-medium text-link! no-underline! hover:underline!"
            @start="handleLogout"
        >
            Sign out
        </TextLink>
    </Form>
</template>

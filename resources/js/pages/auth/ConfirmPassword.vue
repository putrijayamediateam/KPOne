<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Confirm your password',
    },
});
</script>

<template>
    <Head title="Confirm password" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="grid gap-4"
    >
        <div class="grid gap-1.5">
            <Label for="password">Password</Label>
            <PasswordInput
                id="password"
                name="password"
                :aria-invalid="Boolean(errors.password)"
                required
                autofocus
                autocomplete="current-password"
                class="h-12"
            />
            <InputError :message="errors.password" />
        </div>

        <Button
            class="h-12 w-full text-base font-semibold"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            Continue
        </Button>
    </Form>
</template>

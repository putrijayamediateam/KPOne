<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
type Props = {
    passwordRules: string;
};

const props = defineProps<Props>();

// The server's own rules (the passwordrules string), read out as one plain line.
const rulesLine = computed(() => {
    const rules = props.passwordRules;
    const min = /minlength:\s*(\d+)/.exec(rules)?.[1];
    const needs = [
        rules.includes('required: upper')
            ? 'upper and lower case letters'
            : rules.includes('required: lower')
              ? 'letters'
              : null,
        rules.includes('required: digit') ? 'a number' : null,
        rules.includes('required: special') ? 'a symbol' : null,
    ].filter((need): need is string => need !== null);
    const start = min ? `At least ${min} characters` : '';

    if (needs.length === 0) {
        return start ? `${start}.` : '';
    }

    const list =
        needs.length === 1
            ? needs[0]
            : `${needs.slice(0, -1).join(', ')} and ${needs[needs.length - 1]}`;

    return start ? `${start}, with ${list}.` : `Use ${list}.`;
});

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Security settings',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Security settings" />

    <h1 class="sr-only">Security settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Password"
            description="Use a long password you don't use anywhere else."
        />

        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="space-y-6"
            v-slot="{ errors, processing, recentlySuccessful }"
        >
            <div class="grid gap-2">
                <Label for="current_password">Current password</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    class="mt-1 block w-full"
                    autocomplete="current-password"
                    placeholder="Current password"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="password">New password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    placeholder="New password"
                    :passwordrules="props.passwordRules"
                    :aria-describedby="rulesLine ? 'password-rules' : undefined"
                />
                <p
                    v-if="rulesLine"
                    id="password-rules"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ rulesLine }}
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    placeholder="Confirm password"
                    :passwordrules="props.passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    Save
                </Button>
                <p
                    v-if="recentlySuccessful"
                    class="text-sm text-success"
                    role="status"
                >
                    Saved
                </p>
            </div>
        </Form>
    </div>
</template>

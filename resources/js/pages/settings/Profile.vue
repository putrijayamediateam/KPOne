<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageFrame } from '@/components/ui/page-frame';
import { getInitials } from '@/composables/useInitials';
import { formatRoleLabel } from '@/lib/displayLabels';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

// My profile (owner, 29 Dec 2026, prototype A): the blue name card beside Password and Appearance, on one page.
defineOptions({
    layout: { breadcrumbs: [{ title: 'My profile', href: edit() }] },
});
const props = defineProps<{
    mustVerifyEmail: boolean;
    status?: string | null;
    roles: string[];
    passwordRules: string;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user!);
const branch = computed(() => page.props.branchContext?.active?.name);
const role = computed(() => props.roles.map(formatRoleLabel).join(', '));
const editing = ref(false);
const changing = ref(false);
const row =
    'flex min-h-16 flex-wrap items-center gap-x-4 gap-y-2 border-b px-5 py-3 last:border-b-0';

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
        return start;
    }

    const list =
        needs.length === 1
            ? needs[0]
            : `${needs.slice(0, -1).join(', ')} and ${needs[needs.length - 1]}`;

    return start ? `${start}, with ${list}` : `Use ${list}`;
});
</script>

<template>
    <Head title="My profile" />
    <PageFrame width="default">
        <h1 class="text-[26px] font-semibold tracking-[-0.02em] lg:text-[30px]">
            My profile
        </h1>
        <div class="grid items-start gap-4 lg:grid-cols-[340px_minmax(0,1fr)]">
            <section
                class="rounded-2xl bg-[linear-gradient(135deg,#0a5bd6,#1a6ff0)] p-5 text-white shadow-card"
                aria-label="Profile"
            >
                <span
                    class="flex size-14 items-center justify-center rounded-full bg-white/18 text-[18px] font-semibold"
                    aria-hidden="true"
                    >{{ getInitials(user.name) }}</span
                >
                <p
                    class="mt-4 text-[22px] leading-tight font-semibold [overflow-wrap:anywhere]"
                >
                    {{ user.name }}
                </p>
                <p class="mt-1 text-[14px] [overflow-wrap:anywhere]">
                    {{ user.email }}
                </p>
                <p class="mt-1 text-[14px]">
                    {{ [role, branch].filter(Boolean).join(' · ') }}
                </p>
                <button
                    type="button"
                    class="mt-5 min-h-11 w-full cursor-pointer rounded-full bg-white px-4 text-[14px] font-semibold text-[#0a5bd6] focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#0a5bd6] focus-visible:outline-none lg:min-h-10"
                    @click="editing = true"
                >
                    Edit profile
                </button>
            </section>
            <section
                class="rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Sign-in and display"
            >
                <div :class="row">
                    <span class="min-w-0 flex-1">
                        <span class="block text-[14px] font-semibold"
                            >Password</span
                        >
                        <span
                            class="block text-[13px] tracking-[0.15em] text-muted-foreground"
                            aria-hidden="true"
                            >••••••••</span
                        >
                    </span>
                    <Button
                        variant="outline"
                        aria-label="Change password"
                        @click="changing = true"
                        >Change</Button
                    >
                </div>
                <div :class="row">
                    <span
                        class="flex-1 text-[14px] font-semibold max-sm:basis-full"
                        >Appearance</span
                    >
                    <AppearanceTabs />
                </div>
            </section>
        </div>

        <HrFormDialog
            v-model:open="editing"
            title="Edit profile"
            :hero="{ label: role, value: user.name, detail: branch }"
            width="sm:max-w-[520px]"
        >
            <Form
                id="profile-form"
                v-bind="ProfileController.update.form()"
                class="grid gap-4"
                @success="editing = false"
                v-slot="{ errors }"
            >
                <div class="grid gap-2">
                    <Label for="name">Name</Label>
                    <Input
                        id="name"
                        name="name"
                        :default-value="user.name"
                        required
                        autocomplete="name"
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="email">Email address</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        :default-value="user.email"
                        required
                        autocomplete="username"
                    />
                    <InputError :message="errors.email" />
                    <template v-if="mustVerifyEmail && !user.email_verified_at">
                        <p class="text-[13px] text-muted-foreground">
                            Email address not verified.
                            <Link
                                :href="send()"
                                as="button"
                                class="min-h-6 text-link underline underline-offset-4"
                                >Send verification email</Link
                            >
                        </p>
                        <p
                            v-if="status === 'verification-link-sent'"
                            class="text-[13px] font-medium text-success"
                            role="status"
                        >
                            Verification email sent.
                        </p>
                    </template>
                </div>
            </Form>
            <template #foot>
                <Button variant="outline" @click="editing = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="profile-form"
                    data-test="update-profile-button"
                    >Save</Button
                >
            </template>
        </HrFormDialog>

        <HrFormDialog
            v-model:open="changing"
            title="Change password"
            :hero="{ label: 'Password', value: user.name, detail: user.email }"
            width="sm:max-w-[520px]"
        >
            <Form
                id="password-form"
                v-bind="SecurityController.update.form()"
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                :reset-on-error="[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]"
                @success="changing = false"
                v-slot="{ errors }"
            >
                <div class="grid gap-2">
                    <Label for="current_password">Current password</Label>
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        autocomplete="current-password"
                    />
                    <InputError :message="errors.current_password" />
                </div>
                <div class="grid gap-2">
                    <Label for="password">New password</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                        :aria-describedby="
                            rulesLine ? 'password-rules' : undefined
                        "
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
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>
            </Form>
            <template #foot>
                <Button variant="outline" @click="changing = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="password-form"
                    data-test="update-password-button"
                    >Save</Button
                >
            </template>
        </HrFormDialog>
    </PageFrame>
</template>

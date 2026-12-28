<script setup lang="ts">
// HR-14 /hr/messages: which channels KPJaya may use to tell you about your own leave, roster, payslip and claims
// (everyone), each channel's switch, price and monthly cap, and the messages sent (Director, HR Manager). HR-PLAN 15.3.
import { Head } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { useMessagesPage } from '@/composables/hr/useMessagesPage';
import type {
    ChannelSettings,
    MessagesPageProps,
} from '@/composables/hr/useMessagesPage';
import { dots, HR_CARD, HR_H2, HR_ROW } from '@/lib/hr-ui';

const props = defineProps<MessagesPageProps>();

const {
    failure,
    tabs,
    selectTab,
    choosing,
    choose,
    forms,
    dirty,
    errorFor,
    resetForm,
    save,
    sentPages,
    goSent,
    sentRange,
    tone,
} = useMessagesPage(props);

// Page 102 C (owner, 9 Dec 2026): the hero shows the open section's figures from what the page already loaded.
const hero = computed(() => {
    const m = props.messages;

    if (m.tab === 'sent' && m.sent) {
        return {
            label: 'Messages sent',
            value: String(m.sent.total),
            sub: `Status: ${
                m.sent.statuses.find((o) => o.value === m.sent?.status)
                    ?.label ?? 'All'
            }`,
            tiles: [],
        };
    }

    const mine = m.my ?? [];

    return {
        label: 'Channels on for you',
        value: `${mine.filter((c) => c.connected && c.optedIn).length} of ${mine.length}`,
        sub: '',
        tiles: mine.map((c) => ({
            label: c.label,
            value: !c.connected ? 'Not connected' : c.optedIn ? 'On' : 'Off',
        })),
    };
});
// One channel is changed at a time, in a pop-up that starts from the saved values.
const channel = ref<ChannelSettings | null>(null);
const channelForm = computed(() =>
    channel.value ? forms[channel.value.channel] : undefined,
);
const editChannel = (s: ChannelSettings) => {
    resetForm(s);
    channel.value = s;
};
// The list at the left, the chosen message at the right (owner pick 4B, 28 Dec 2026). The texts are the fixed templates.
const WHEN: Record<string, [string, string]> = {
    leave_decided: ['Leave', 'When leave is approved or rejected'],
    roster_ready: ['Roster', 'When a new week is ready'],
    payslip_ready: ['Payslip', 'When a payslip is ready'],
    claim_decided: ['Claim', 'When a claim is decided or paid'],
};
const previewCode = ref('');
const preview = computed(
    () =>
        props.messages.templates.find((t) => t.code === previewCode.value) ??
        props.messages.templates[0],
);
const countLine = (s: ChannelSettings) =>
    [
        `${s.month}: ${s.sent} sent${s.monthlyCap ? ` of ${s.monthlyCap}` : ''}`,
        s.cost && `cost ${s.cost}`,
        s.failed && `${s.failed} failed`,
        s.skipped && `${s.skipped} not sent (cap reached)`,
    ]
        .filter(Boolean)
        .join(' · ');
const tabCount = (value: string): number | null =>
    value === 'sent' && props.messages.sent ? props.messages.sent.total : null;
// Owner, 9 Dec 2026 ("a lot of words"): the long explanations fold into closed rows; one line each stays in view.
const FOLD =
    'group rounded-[26px] bg-card text-sm shadow-card ring-1 ring-foreground/[0.04]';
const FOLD_SUMMARY =
    'flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-[26px] px-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden';
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_TILE =
    'relative flex min-w-0 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:min-w-36';
</script>

<template>
    <Head :title="messages.tab === 'settings' ? 'HR Policies' : 'Messages'" />
    <!-- Message channels, a page of HR Policies -->
    <template v-if="messages.tab === 'settings' && messages.settings">
        <HrPolicies section="messages" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
            data-test="message-settings"
        >
            <ErrorState v-if="failure" :message="failure" />
            <div class="grid gap-3 md:grid-cols-3">
                <section
                    v-for="s in messages.settings"
                    :key="s.channel"
                    :class="HR_CARD"
                    class="flex min-w-0 flex-col gap-1 p-4"
                    :data-test="`settings-${s.channel}`"
                >
                    <div class="flex min-h-8 items-center gap-2">
                        <h2 class="min-w-0 flex-1 text-[14.5px] font-semibold">
                            {{ s.label }}
                        </h2>
                        <StatusBadge
                            v-if="!s.connected"
                            status="not_connected"
                            label="Not connected"
                            tone="neutral"
                        />
                        <template v-else>
                            <StatusBadge
                                :status="s.enabled ? 'on' : 'off'"
                                :label="s.enabled ? 'On' : 'Off'"
                                :tone="s.enabled ? 'success' : 'neutral'"
                            />
                            <Button
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Change ${s.label}`"
                                @click="editChannel(s)"
                                >Change</Button
                            >
                        </template>
                    </div>
                    <template v-if="s.connected">
                        <p class="text-[13px] text-muted-foreground">
                            {{
                                dots(
                                    `${s.people} staff chose it`,
                                    s.price
                                        ? `${s.price} a message`
                                        : 'no price set',
                                    s.monthlyCap
                                        ? `cap ${s.monthlyCap} a month`
                                        : 'no cap set',
                                )
                            }}
                        </p>
                        <p
                            class="text-[13px] text-muted-foreground tabular-nums"
                            :data-test="`count-${s.channel}`"
                        >
                            {{ countLine(s) }}
                        </p>
                    </template>
                </section>
            </div>
            <section
                :class="HR_CARD"
                class="grid gap-4 p-4 md:grid-cols-[1fr_1.15fr]"
                data-test="what-staff-can-be-told"
            >
                <div class="min-w-0">
                    <h2 :class="HR_H2" class="mb-2">Messages staff receive</h2>
                    <div
                        class="flex flex-col gap-0.5"
                        role="group"
                        aria-label="Messages staff receive"
                    >
                        <button
                            v-for="t in messages.templates"
                            :key="t.code"
                            type="button"
                            class="min-h-11 cursor-pointer rounded-[12px] px-3 py-2.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                t.code === preview?.code
                                    ? 'bg-info-wash'
                                    : 'hover:bg-muted/60'
                            "
                            :aria-pressed="t.code === preview?.code"
                            @click="previewCode = t.code"
                        >
                            <span class="block font-semibold">{{
                                WHEN[t.code]?.[0] ?? t.label
                            }}</span>
                            <span
                                v-if="WHEN[t.code]"
                                class="block text-[13px] text-muted-foreground"
                                >{{ WHEN[t.code][1] }}</span
                            >
                        </button>
                    </div>
                </div>
                <div
                    class="flex flex-col gap-3 rounded-[16px] bg-muted/60 p-4"
                    aria-live="polite"
                >
                    <p class="text-center text-[12.5px] text-muted-foreground">
                        Preview
                    </p>
                    <div
                        v-if="preview"
                        class="flex max-w-[24rem] flex-col gap-1.5 rounded-[18px] rounded-bl-[5px] bg-card px-4 py-3 shadow-card"
                    >
                        <p
                            v-for="(line, i) in preview.example.split('\n\n')"
                            :key="i"
                            :class="
                                i > 0 && 'text-[13px] text-muted-foreground'
                            "
                        >
                            {{ line }}
                        </p>
                    </div>
                </div>
            </section>
        </div>
        <HrFormDialog
            :open="channel !== null"
            :title="`Change ${channel?.label ?? ''}`"
            description="A channel sends only when it is connected, switched on here and under its monthly cap. The price is the clinic's own figure, used to show this month's cost; KPJaya ships no number."
            :hero="{
                label: 'Channel',
                value: channel?.label,
                detail: channelForm?.enabled ? 'Switched on' : 'Switched off',
            }"
            width="sm:max-w-[520px]"
            data-test="channel-sheet"
            @update:open="(v: boolean) => !v && (channel = null)"
        >
            <form
                v-if="channel && channelForm"
                id="channel-form"
                class="grid gap-4 sm:grid-cols-2"
                @submit.prevent="save(channel, () => (channel = null))"
            >
                <div class="sm:col-span-2">
                    <label class="flex min-h-11 items-center gap-3 text-sm"
                        ><input
                            v-model="channelForm.enabled"
                            type="checkbox"
                            class="size-5"
                            :aria-invalid="
                                errorFor(channel.channel, 'enabled')
                                    ? 'true'
                                    : undefined
                            "
                            aria-describedby="channel-enabled-error"
                            :data-test="`enabled-${channel.channel}`"
                        />
                        Switched on</label
                    >
                    <InputError
                        id="channel-enabled-error"
                        :message="errorFor(channel.channel, 'enabled')"
                    />
                </div>
                <div class="grid content-start gap-1.5">
                    <Label for="channel-price">Price per message (RM)</Label>
                    <Input
                        id="channel-price"
                        v-model="channelForm.price"
                        inputmode="decimal"
                        placeholder="Not set"
                        class="max-lg:min-h-11"
                        :aria-invalid="
                            errorFor(channel.channel, 'price')
                                ? 'true'
                                : undefined
                        "
                        aria-describedby="channel-price-error"
                    />
                    <InputError
                        id="channel-price-error"
                        :message="errorFor(channel.channel, 'price')"
                    />
                </div>
                <div class="grid content-start gap-1.5">
                    <Label for="channel-cap">Monthly cap</Label>
                    <Input
                        id="channel-cap"
                        v-model="channelForm.cap"
                        inputmode="numeric"
                        placeholder="Not set"
                        class="max-lg:min-h-11"
                        :aria-invalid="
                            errorFor(channel.channel, 'monthly_cap')
                                ? 'true'
                                : undefined
                        "
                        aria-describedby="channel-cap-error"
                    />
                    <InputError
                        id="channel-cap-error"
                        :message="errorFor(channel.channel, 'monthly_cap')"
                    />
                </div>
            </form>
            <template #foot>
                <Button type="button" variant="outline" @click="channel = null"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="channel-form"
                    :disabled="
                        !channel ||
                        !channelForm ||
                        !dirty(channel) ||
                        channelForm.processing
                    "
                    data-test="channel-save"
                    >{{ channelForm?.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>
    </template>
    <div
        v-else
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        data-test="hr-messages"
    >
        <!-- Owner, 9 Dec 2026: on every width the order is title, branch line, hub tabs, then this page's section pills.
             Below 1024 px the header lets its parts join this column so the hub tabs can sit before the section pills. -->
        <div
            class="mx-5 flex flex-col gap-4 max-lg:gap-3 max-lg:[&>header>.kp-control-group]:order-2"
        >
            <PageHeader
                eyebrow="Human Capital"
                title="Messages"
                class="max-lg:contents"
            >
                <template v-if="tabs.length > 1" #actions>
                    <nav
                        aria-label="Message sections"
                        class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                    >
                        <SlidingPill remember="hr-messages-tabs" />
                        <button
                            v-for="t in tabs"
                            :key="t.value"
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            :class="
                                messages.tab === t.value
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-current="
                                messages.tab === t.value ? 'page' : undefined
                            "
                            @click="selectTab(t.value)"
                        >
                            {{ t.label }}
                            <span
                                v-if="tabCount(t.value) !== null"
                                class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                                >{{ tabCount(t.value) }}</span
                            >
                        </button>
                    </nav>
                </template>
            </PageHeader>
            <div class="max-lg:order-1">
                <HrHubTabs hub="notices" current="messages" />
            </div>
        </div>
        <div class="-mt-2 flex flex-col gap-1">
            <p class="text-[13px] text-muted-foreground">
                Choose how KPJaya tells you about your own leave, roster,
                payslip and claims. Messages never carry an amount, a reason or
                anything about patients.
            </p>
            <SyntheticNote />
        </div>

        <section
            :class="HERO"
            aria-label="Messages at a glance"
            data-test="messages-hero"
        >
            <span
                aria-hidden="true"
                class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
            ></span>
            <div class="relative flex min-w-0 flex-1 flex-col gap-0.5">
                <p class="text-[13px] text-white/85">{{ hero.label }}</p>
                <p
                    class="text-[34px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                >
                    {{ hero.value }}
                </p>
                <p
                    v-if="messages.tab === 'my'"
                    class="text-[13px] text-white/85"
                >
                    You always see these in KPJaya. Choose a channel to also get
                    them there. Nothing is on unless you turn it on.
                </p>
                <p v-else-if="hero.sub" class="text-[13px] text-white/85">
                    {{ hero.sub }}
                </p>
            </div>
            <dl
                v-if="hero.tiles.length"
                class="relative grid grid-cols-2 gap-2.5 sm:flex"
            >
                <div v-for="t in hero.tiles" :key="t.label" :class="HERO_TILE">
                    <dt class="text-xs text-white/85">{{ t.label }}</dt>
                    <dd
                        class="text-[17px] font-semibold whitespace-nowrap tabular-nums lg:text-[20px]"
                    >
                        {{ t.value }}
                    </dd>
                </div>
            </dl>
        </section>

        <ErrorState v-if="failure" :message="failure" />

        <!-- My messages -->
        <section
            v-if="messages.tab === 'my' && messages.my"
            aria-labelledby="my-messages-title"
            class="flex flex-col gap-3"
            data-test="my-messages"
        >
            <h2 id="my-messages-title" class="sr-only">My messages</h2>
            <div
                class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start"
            >
                <div class="flex min-w-0 flex-col gap-3">
                    <article
                        v-for="c in messages.my"
                        :key="c.channel"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        :title="c.connected ? undefined : c.notConnected"
                        :data-test="`my-channel-${c.channel}`"
                    >
                        <div class="min-w-0">
                            <h3 class="font-semibold">{{ c.label }}</h3>
                            <p
                                v-if="c.connected"
                                class="text-sm break-words text-muted-foreground"
                            >
                                <template v-if="c.address"
                                    >To {{ c.address }}, the address you sign in
                                    with.</template
                                >
                                <template v-if="c.connected && !c.switchedOn">
                                    HR has not switched this channel on yet, so
                                    nothing is sent for now.</template
                                >
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <StatusBadge
                                v-if="!c.connected"
                                status="not_connected"
                                label="Not connected"
                                tone="neutral"
                            />
                            <StatusBadge
                                v-else
                                :status="c.optedIn ? 'on' : 'off'"
                                :label="c.optedIn ? 'On' : 'Off'"
                                :tone="c.optedIn ? 'success' : 'neutral'"
                            />
                            <!-- A channel that is not connected has no button: there is nothing to choose (Daniel, HR-14). -->
                            <Button
                                v-if="c.optedIn"
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="choosing.processing"
                                :aria-label="`Turn off ${c.label} messages`"
                                :data-test="`my-off-${c.channel}`"
                                @click="choose(c, false)"
                                >Turn off</Button
                            >
                            <Button
                                v-else-if="c.connected"
                                class="max-lg:min-h-11"
                                :disabled="choosing.processing"
                                :aria-label="`Turn on ${c.label} messages`"
                                :data-test="`my-on-${c.channel}`"
                                @click="choose(c, true)"
                                >Turn on</Button
                            >
                        </div>
                    </article>
                </div>
                <section
                    class="flex flex-col gap-2 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="what-sent-title"
                >
                    <h3 id="what-sent-title" class="font-semibold">
                        What you would get
                    </h3>
                    <ul class="flex flex-col text-sm">
                        <li v-for="t in messages.templates" :key="t.code">
                            <details
                                class="group/row border-t border-foreground/5 first:border-t-0"
                            >
                                <summary
                                    class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                                >
                                    {{ t.label }}
                                    <ChevronDown
                                        class="size-4 shrink-0 text-muted-foreground transition-transform group-open/row:rotate-180"
                                        aria-hidden="true"
                                    />
                                </summary>
                                <p class="pb-3 text-muted-foreground">
                                    "{{ t.example }}"
                                </p>
                            </details>
                        </li>
                    </ul>
                </section>
            </div>
        </section>

        <!-- Sent -->
        <section
            v-if="messages.tab === 'sent' && messages.sent"
            aria-labelledby="sent-title"
            class="flex flex-col gap-3"
            data-test="sent-messages"
        >
            <h2 id="sent-title" class="sr-only">Sent messages</h2>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    One row per message. The text itself is never kept.
                    <span
                        v-if="sentRange"
                        class="block tabular-nums"
                        data-test="sent-range"
                        >{{ sentRange }}.</span
                    >
                </p>
                <div class="flex w-full flex-col gap-1.5 sm:w-56">
                    <Label id="sent-status-label">Status</Label>
                    <OperationalSelect
                        :model-value="messages.sent.status"
                        :options="messages.sent.statuses"
                        label="Status"
                        labelledby="sent-status-label"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="(v) => goSent(1, String(v))"
                    />
                </div>
            </div>
            <EmptyState
                v-if="!messages.sent.rows.length"
                :title="
                    messages.sent.status === 'all'
                        ? 'No messages sent yet.'
                        : 'No messages with this status.'
                "
                :description="
                    messages.sent.status === 'all'
                        ? 'Messages appear here once staff choose a channel and HR switches it on.'
                        : 'Choose All to see every message.'
                "
            />
            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="r in messages.sent.rows"
                    :key="r.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
                    data-test="sent-row"
                >
                    <div class="min-w-0">
                        <p class="font-medium break-words">{{ r.to }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ r.template }} · {{ r.channel }} · {{ r.at }}
                            <template v-if="r.error"> · {{ r.error }}</template>
                        </p>
                    </div>
                    <StatusBadge
                        :status="r.status"
                        :label="r.statusLabel"
                        :tone="tone(r.status)"
                    />
                </li>
            </ul>
            <nav
                v-if="sentPages > 1"
                class="flex items-center justify-between gap-2 text-sm"
                aria-label="Sent message pages"
            >
                <Button
                    variant="outline"
                    class="max-lg:min-h-11"
                    :disabled="messages.sent.page <= 1"
                    @click="goSent(messages.sent.page - 1)"
                    >Previous</Button
                >
                <span class="tabular-nums"
                    >Page {{ messages.sent.page }} of {{ sentPages }}</span
                >
                <Button
                    variant="outline"
                    class="max-lg:min-h-11"
                    :disabled="messages.sent.page >= sentPages"
                    @click="goSent(messages.sent.page + 1)"
                    >Next</Button
                >
            </nav>
        </section>

        <!-- What staff can be told: the fixed templates, for the people who manage the channels -->
        <details
            v-if="messages.tab !== 'my'"
            :class="FOLD"
            data-test="what-staff-can-be-told"
        >
            <summary :class="FOLD_SUMMARY">
                What staff can be told
                <ChevronDown
                    class="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <div class="flex flex-col gap-2 px-4 pb-4">
                <p class="text-muted-foreground">
                    KPJaya sends only these messages. Nobody types message text,
                    so a message never carries a patient, an amount, a leave
                    type or reason, or an identity or bank value.
                </p>
                <ul class="flex flex-col gap-1.5">
                    <li v-for="t in messages.templates" :key="t.code">
                        <span class="font-medium">{{ t.label }}:</span>
                        <span class="text-muted-foreground">
                            "{{ t.example }}"</span
                        >
                    </li>
                </ul>
            </div>
        </details>
    </div>
</template>

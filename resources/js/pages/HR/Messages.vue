<script setup lang="ts">
// HR-14 /hr/messages: which channels KPJaya may use to tell you about your own leave, roster, payslip and claims
// (everyone), each channel's switch, price and monthly cap, and the messages sent (Director, HR Manager). HR-PLAN 15.3.
import { Head } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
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
import type { MessagesPageProps } from '@/composables/hr/useMessagesPage';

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
    save,
    sentPages,
    goSent,
    sentRange,
    tone,
} = useMessagesPage(props);

// Page 102 C (owner, 9 Dec 2026): the hero shows the open section's figures from what the page already loaded.
const sum = (values: number[]) => values.reduce((a, b) => a + b, 0);
const hero = computed(() => {
    const m = props.messages;

    if (m.tab === 'settings' && m.settings) {
        const on = m.settings.filter((c) => c.connected && c.enabled).length;

        return {
            label: 'Channels switched on',
            value: `${on} of ${m.settings.length}`,
            sub: m.settings[0] ? `${m.settings[0].month} so far` : '',
            tiles: [
                {
                    label: 'Sent',
                    value: String(sum(m.settings.map((c) => c.sent))),
                },
                {
                    label: 'Failed',
                    value: String(sum(m.settings.map((c) => c.failed))),
                },
                {
                    label: 'Not sent (cap reached)',
                    value: String(sum(m.settings.map((c) => c.skipped))),
                },
            ],
        };
    }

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
    <Head title="Messages" />
    <div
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

        <!-- Settings -->
        <section
            v-if="messages.tab === 'settings' && messages.settings"
            aria-labelledby="settings-title"
            class="flex flex-col gap-3"
            data-test="message-settings"
        >
            <h2 id="settings-title" class="sr-only">Channel settings</h2>
            <div class="grid items-start gap-3 xl:grid-cols-3">
                <article
                    v-for="s in messages.settings"
                    :key="s.channel"
                    class="@container flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    :data-test="`settings-${s.channel}`"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <h3 class="font-semibold">{{ s.label }}</h3>
                            <p
                                v-if="s.connected"
                                class="text-sm text-muted-foreground"
                            >
                                {{ s.people }} staff chose it.
                            </p>
                        </div>
                        <StatusBadge
                            v-if="!s.connected"
                            status="not_connected"
                            label="Not connected"
                            tone="neutral"
                        />
                        <StatusBadge
                            v-else
                            :status="s.enabled ? 'on' : 'off'"
                            :label="s.enabled ? 'On' : 'Off'"
                            :tone="s.enabled ? 'success' : 'neutral'"
                        />
                    </div>
                    <p
                        v-if="s.connected"
                        class="text-sm tabular-nums"
                        :data-test="`count-${s.channel}`"
                    >
                        {{ s.month }}: {{ s.sent }} sent<template
                            v-if="s.monthlyCap"
                        >
                            of {{ s.monthlyCap }}</template
                        ><template v-if="s.cost"> · cost {{ s.cost }}</template
                        ><template v-if="s.failed">
                            · {{ s.failed }} failed</template
                        ><template v-if="s.skipped">
                            · {{ s.skipped }} not sent (cap reached)</template
                        >
                    </p>
                    <p
                        v-if="!s.connected"
                        class="text-sm text-muted-foreground"
                        :data-test="`settings-closed-${s.channel}`"
                    >
                        Settings open when this channel is connected.
                    </p>
                    <form
                        v-if="forms[s.channel] && s.connected"
                        class="grid gap-3 @xl:grid-cols-[minmax(0,1fr)_12rem_10rem_auto] @xl:items-start"
                        @submit.prevent="save(s)"
                    >
                        <!-- Centred on the fields beside it: their label (20 px) and gap (6 px) sit above them. -->
                        <div class="flex flex-col gap-1 @xl:pt-[1.375rem]">
                            <label
                                class="flex min-h-11 items-center gap-3 text-sm"
                            >
                                <input
                                    v-model="forms[s.channel].enabled"
                                    type="checkbox"
                                    class="size-5"
                                    :disabled="!s.connected"
                                    :aria-invalid="
                                        errorFor(s.channel, 'enabled')
                                            ? 'true'
                                            : undefined
                                    "
                                    :aria-describedby="`enabled-${s.channel}-error`"
                                    :data-test="`enabled-${s.channel}`"
                                />
                                Switched on
                            </label>
                            <InputError
                                :id="`enabled-${s.channel}-error`"
                                :message="errorFor(s.channel, 'enabled')"
                            />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`price-${s.channel}`"
                                >Price per message (RM)</Label
                            >
                            <Input
                                :id="`price-${s.channel}`"
                                v-model="forms[s.channel].price"
                                inputmode="decimal"
                                placeholder="Not set"
                                class="max-lg:min-h-11"
                                :disabled="!s.connected"
                                :aria-invalid="
                                    errorFor(s.channel, 'price')
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="`price-${s.channel}-error`"
                            />
                            <InputError
                                :id="`price-${s.channel}-error`"
                                :message="errorFor(s.channel, 'price')"
                            />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`cap-${s.channel}`">Monthly cap</Label>
                            <Input
                                :id="`cap-${s.channel}`"
                                v-model="forms[s.channel].cap"
                                inputmode="numeric"
                                placeholder="Not set"
                                class="max-lg:min-h-11"
                                :disabled="!s.connected"
                                :aria-invalid="
                                    errorFor(s.channel, 'monthly_cap')
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="`cap-${s.channel}-error`"
                            />
                            <InputError
                                :id="`cap-${s.channel}-error`"
                                :message="errorFor(s.channel, 'monthly_cap')"
                            />
                        </div>
                        <Button
                            type="submit"
                            class="max-lg:min-h-11 @xl:mt-[1.625rem]"
                            :variant="dirty(s) ? 'default' : 'outline'"
                            :disabled="
                                !s.connected ||
                                !dirty(s) ||
                                forms[s.channel].processing
                            "
                            :data-test="`save-${s.channel}`"
                            >Save</Button
                        >
                    </form>
                </article>
            </div>
            <details :class="FOLD" data-test="settings-how">
                <summary :class="FOLD_SUMMARY">
                    How sending works
                    <ChevronDown
                        class="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </summary>
                <!-- prettier-ignore -->
                <p class="px-4 pb-4 text-muted-foreground">
                    A channel sends only when it is connected, switched on here and under its
                    monthly cap. The price is the clinic's own figure, used to show this
                    month's cost; KPJaya ships no number.
                </p>
            </details>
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

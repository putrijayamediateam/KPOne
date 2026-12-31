<script setup lang="ts">
// HR-14 /hr/messages: which channels KPJaya may use to tell you about your own leave, roster, payslip and claims
// (everyone), each channel's switch, price and monthly cap, and the messages sent (Director, HR Manager). HR-PLAN 15.3.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import MessageSamples from '@/components/hr/notices/MessageSamples.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { useMessagesPage } from '@/composables/hr/useMessagesPage';
import type {
    ChannelSettings,
    MessagesPageProps,
} from '@/composables/hr/useMessagesPage';
import { dots, HR_CARD, HR_CHIP, HR_H2, HR_ROW, HR_TABLE } from '@/lib/hr-ui';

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

const mine = computed(() => props.messages.my ?? []);
const on = computed(() => mine.value.filter((c) => c.connected && c.optedIn));
const summary = computed(() =>
    props.messages.sent
        ? {
              label: 'Messages to staff',
              headline: props.messages.sent.total
                  ? `${props.messages.sent.total} ${sentLabel.value}`
                  : 'None yet',
              line: 'The text itself is never kept.',
          }
        : {
              label: 'Channels on for you',
              headline: on.value.length
                  ? on.value.map((c) => c.label).join(', ')
                  : 'None',
              line: 'You always see these messages in KPJaya. A channel is an extra copy.',
          },
);
const sentLabel = computed(() => {
    const status = props.messages.sent?.status ?? 'all';

    return status === 'all'
        ? 'recorded'
        : (props.messages.sent?.statuses
              .find((o) => o.value === status)
              ?.label.toLowerCase() ?? '');
});
const sentChip = (status: string) =>
    ({
        success: HR_CHIP.green,
        accent: HR_CHIP.blue,
        danger: HR_CHIP.red,
        warning: HR_CHIP.amber,
        neutral: HR_CHIP.grey,
    })[tone(status)];
// One channel is changed at a time, in a pop-up that starts from the saved values.
const channel = ref<ChannelSettings | null>(null);
const channelForm = computed(() =>
    channel.value ? forms[channel.value.channel] : undefined,
);
const editChannel = (s: ChannelSettings) => {
    resetForm(s);
    channel.value = s;
};
const countLine = (s: ChannelSettings) =>
    [
        `${s.month}: ${s.sent} sent${s.monthlyCap ? ` of ${s.monthlyCap}` : ''}`,
        s.cost && `cost ${s.cost}`,
        s.failed && `${s.failed} failed`,
        s.skipped && `${s.skipped} not sent (cap reached)`,
    ]
        .filter(Boolean)
        .join(' · ');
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
            <MessageSamples
                title="Messages staff receive"
                :templates="messages.templates"
                data-test="what-staff-can-be-told"
            />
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
    <template v-else>
        <ConductHead title="Messages" hub="notices" current="messages">
            About your own leave, roster, payslip and claims. Messages never
            carry an amount, a reason or anything about patients.
        </ConductHead>
        <div
            class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
            data-test="hr-messages"
        >
            <ErrorState v-if="failure" :message="failure" />
            <ConductHero v-bind="summary" />
            <section
                :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
                aria-labelledby="messages-title"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="messages-title" :class="HR_H2">
                            {{
                                messages.sent ? 'Sent messages' : 'My messages'
                            }}
                        </h2>
                        <p
                            v-if="messages.sent && sentRange"
                            class="text-[13px] text-muted-foreground tabular-nums"
                            data-test="sent-range"
                        >
                            {{ sentRange }}.
                        </p>
                        <p
                            v-else-if="messages.my"
                            class="text-[13px] text-muted-foreground"
                        >
                            Nothing is on unless you turn it on.
                        </p>
                    </div>
                    <PolicyTabs
                        v-if="tabs.length > 1"
                        :model-value="messages.tab"
                        :options="tabs"
                        label="Message sections"
                        remember="hr-messages-tabs"
                        @update:model-value="selectTab"
                    />
                </div>

                <!-- My messages -->
                <OperationalTable
                    v-if="messages.my"
                    label="My messages"
                    :columns="4"
                    fit
                    min-width="560px"
                    :class="HR_TABLE"
                    data-test="my-messages"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Channel</th>
                            <th scope="col">Sent to</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="c in messages.my"
                            :key="c.channel"
                            :data-test="`my-channel-${c.channel}`"
                        >
                            <td class="font-semibold">{{ c.label }}</td>
                            <td class="break-words">
                                {{ (c.connected && c.address) || '-' }}
                                <span
                                    v-if="c.connected && !c.switchedOn"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >HR has not switched this channel on yet, so
                                    nothing is sent for now.</span
                                >
                            </td>
                            <td>
                                <span
                                    v-if="!c.connected"
                                    :class="HR_CHIP.grey"
                                    :title="c.notConnected"
                                    >Not connected</span
                                >
                                <span
                                    v-else
                                    :class="
                                        c.optedIn ? HR_CHIP.green : HR_CHIP.grey
                                    "
                                    >{{ c.optedIn ? 'On' : 'Off' }}</span
                                >
                            </td>
                            <!-- A channel that is not connected has no button: there is nothing to choose (Daniel, HR-14). -->
                            <td class="text-right">
                                <Button
                                    v-if="c.optedIn"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :disabled="choosing.processing"
                                    :aria-label="`Turn off ${c.label} messages`"
                                    :data-test="`my-off-${c.channel}`"
                                    @click="choose(c, false)"
                                    >Turn off</Button
                                >
                                <Button
                                    v-else-if="c.connected"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :disabled="choosing.processing"
                                    :aria-label="`Turn on ${c.label} messages`"
                                    :data-test="`my-on-${c.channel}`"
                                    @click="choose(c, true)"
                                    >Turn on</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>

                <!-- Sent -->
                <template v-if="messages.sent">
                    <PolicyTabs
                        :model-value="messages.sent.status"
                        :options="messages.sent.statuses"
                        label="Message status"
                        remember="hr-messages-status"
                        data-test="sent-status"
                        @update:model-value="(v) => goSent(1, v)"
                    />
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
                    <OperationalTable
                        v-else
                        label="Sent messages"
                        :columns="4"
                        fit
                        min-width="620px"
                        :class="HR_TABLE"
                        data-test="sent-messages"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Staff</th>
                                <th scope="col">Message</th>
                                <th scope="col">Time</th>
                                <th scope="col">Status</th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="r in messages.sent.rows"
                                :key="r.id"
                                data-test="sent-row"
                            >
                                <td class="font-semibold break-words">
                                    {{ r.to }}
                                </td>
                                <td>
                                    {{ r.template }}
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ r.channel }}</span
                                    >
                                </td>
                                <td>{{ r.at }}</td>
                                <td>
                                    <span :class="sentChip(r.status)">{{
                                        r.statusLabel
                                    }}</span>
                                    <span
                                        v-if="r.error"
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ r.error }}</span
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                    <nav
                        v-if="sentPages > 1"
                        class="flex items-center justify-between gap-2 text-sm"
                        aria-label="Sent message pages"
                    >
                        <Button
                            variant="outline"
                            :class="HR_ROW"
                            :disabled="messages.sent.page <= 1"
                            @click="goSent(messages.sent.page - 1)"
                            >Previous</Button
                        >
                        <span class="tabular-nums"
                            >Page {{ messages.sent.page }} of
                            {{ sentPages }}</span
                        >
                        <Button
                            variant="outline"
                            :class="HR_ROW"
                            :disabled="messages.sent.page >= sentPages"
                            @click="goSent(messages.sent.page + 1)"
                            >Next</Button
                        >
                    </nav>
                </template>
            </section>
            <MessageSamples
                :title="
                    messages.my
                        ? 'Messages you receive'
                        : 'Messages staff receive'
                "
                :templates="messages.templates"
                data-test="what-staff-can-be-told"
            />
        </div>
    </template>
</template>

<script setup lang="ts">
// HR-10b one appraisal: the manager rates each criterion 1 to 5 with a comment and sends it; the person reads it and may
// add one comment; a Director signs it off. The attendance, leave and overtime summary is read only (live while a draft,
// frozen once sent). No total score.
import { Head } from '@inertiajs/vue3';
import { AlertTriangle, Check } from '@lucide/vue';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { useAppraisalPage } from '@/composables/hr/useAppraisalPage';
import type { AppraisalPageProps } from '@/composables/hr/useAppraisalPage';

const props = defineProps<AppraisalPageProps>();
const {
    errors,
    failure,
    back,
    day,
    hours,
    form,
    unrated,
    confirmSend,
    submit,
    comment,
    sendComment,
    confirmSignOff,
    signBusy,
    signOff,
    textareaClass,
} = useAppraisalPage(props);

// Layout B (owner, 9 Dec 2026): the person and the appraisal's steps on the left, the ratings on the right.
const CARD =
    'flex flex-col gap-2 rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]';
const initials = computed(() =>
    props.appraisal.person
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join(''),
);
// The one-Director case reads 'signed off by the same person' (owner, 11 Nov 2026).
const signedBySame = computed(() => {
    const appraisal = props.appraisal;

    return Boolean(appraisal.signedOffBy && appraisal.sameSigner);
});
// The four steps, from what the server already sends; a step is done once its date is known.
const steps = computed(() => {
    const a = props.appraisal;

    return [
        {
            k: a.status === 'draft' ? 'Being rated' : 'Rated',
            done: a.status !== 'draft',
            when: a.appraiser,
        },
        { k: 'Sent', done: Boolean(a.sentOn), when: a.sentOn },
        {
            k: a.own ? 'Your comment' : 'Their comment',
            done: Boolean(a.staffComment),
            when: a.staffComment
                ? a.staffCommentedOn
                : a.status === 'signed_off'
                  ? 'None'
                  : a.status === 'sent'
                    ? 'Waiting'
                    : null,
        },
        { k: 'Signed off', done: a.status === 'signed_off', when: null },
    ];
});
</script>

<template>
    <Head :title="`Appraisal · ${appraisal.person}`" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-appraisal"
    >
        <PageHeader eyebrow="Human Capital" title="Appraisal">
            <template #back>
                <BackLink :href="back" label="Appraisals" />
            </template>
            <template #title-extra>
                <StatusBadge
                    :status="appraisal.status"
                    :label="appraisal.statusLabel"
                    :tone="
                        appraisal.status === 'signed_off'
                            ? 'success'
                            : appraisal.status === 'sent'
                              ? 'accent'
                              : 'neutral'
                    "
                />
            </template>
        </PageHeader>
        <SyntheticNote />
        <ErrorState
            v-if="failure && !confirmSend && !confirmSignOff"
            :message="failure"
        />
        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 lg:grid-cols-[300px_minmax(0,1fr)]"
        >
            <!-- On a phone the ratings come right after the person and sign-off; the attendance summary follows. -->
            <div class="flex min-w-0 flex-col gap-4 max-lg:contents">
                <!-- The person and the appraisal's steps -->
                <section
                    aria-labelledby="person-title"
                    :class="[CARD, 'max-lg:order-1']"
                    data-test="appraisal-person"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 flex-none items-center justify-center rounded-full bg-info-wash text-sm font-semibold text-info"
                            aria-hidden="true"
                            >{{ initials }}</span
                        >
                        <div class="min-w-0">
                            <h2
                                id="person-title"
                                class="text-[15px] font-semibold break-words"
                            >
                                {{ appraisal.person }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ appraisal.cycle.name }} ·
                                {{ appraisal.cycle.period }}
                            </p>
                        </div>
                    </div>
                    <ol
                        class="mt-1 flex flex-col border-t border-border/60 pt-2"
                        aria-label="Appraisal steps"
                    >
                        <li
                            v-for="(step, i) in steps"
                            :key="step.k"
                            class="flex min-h-9 items-center gap-2.5 text-sm"
                        >
                            <span
                                class="flex size-6 flex-none items-center justify-center rounded-full text-xs font-bold"
                                :class="
                                    step.done
                                        ? 'bg-success-wash text-success'
                                        : 'bg-muted text-muted-foreground'
                                "
                                ><Check
                                    v-if="step.done"
                                    class="size-3.5"
                                    aria-hidden="true"
                                /><template v-else>{{ i + 1 }}</template></span
                            ><span class="flex-1 whitespace-nowrap"
                                >{{ step.k
                                }}<span v-if="step.done" class="sr-only">
                                    (done)</span
                                ></span
                            ><span
                                v-if="i < 3"
                                class="text-right text-xs text-muted-foreground"
                                >{{ step.when ?? '—' }}</span
                            ><span
                                v-else
                                class="text-right text-xs text-muted-foreground"
                                ><template v-if="signedBySame"
                                    >signed off by the same person on
                                    {{ appraisal.signedOffOn }}</template
                                ><template v-else-if="appraisal.signedOffBy"
                                    >{{ appraisal.signedOffBy }},
                                    {{ appraisal.signedOffOn }}</template
                                ><template v-else>—</template></span
                            >
                        </li>
                    </ol>
                </section>

                <section
                    v-if="
                        appraisal.can.signOff ||
                        (!appraisal.own && appraisal.signOffFrom)
                    "
                    aria-labelledby="sign-off-title"
                    :class="[CARD, 'max-lg:order-2']"
                >
                    <h2 id="sign-off-title" class="text-sm font-semibold">
                        Sign-off
                    </h2>
                    <p
                        v-if="!appraisal.own && appraisal.signOffFrom"
                        class="text-sm text-muted-foreground"
                        data-test="appraisal-sign-off-wait"
                    >
                        {{ appraisal.person }} has
                        {{ appraisal.commentDays }} days to comment. A Director
                        can sign off once they comment, or from
                        {{ appraisal.signOffFrom }}.
                    </p>
                    <div v-if="appraisal.can.signOff">
                        <Button
                            class="max-lg:min-h-11"
                            data-test="appraisal-sign-off"
                            @click="confirmSignOff = true"
                            >Sign off</Button
                        >
                    </div>
                </section>

                <!-- Read-only summary for the cycle's dates -->
                <section
                    aria-labelledby="summary-title"
                    :class="[CARD, 'max-lg:order-4']"
                    data-test="appraisal-summary"
                >
                    <h2 id="summary-title" class="text-sm font-semibold">
                        Attendance, leave and overtime in this period
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            appraisal.summaryLive
                                ? 'Worked out now from Human Capital; it is frozen when the appraisal is sent.'
                                : 'As it was when the appraisal was sent.'
                        }}
                    </p>
                    <p
                        v-if="appraisal.summary?.partial"
                        class="text-sm text-muted-foreground"
                        data-test="summary-partial"
                    >
                        Attendance as of {{ day(appraisal.summary.asOf) }}: the
                        period had not ended yet.
                    </p>
                    <p
                        v-if="appraisal.summary?.rulesMissing"
                        class="flex items-start gap-2 text-sm text-warning-strong"
                        data-test="summary-rules-missing"
                    >
                        <AlertTriangle
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            ><span class="font-semibold">Note:</span> attendance
                            rules were not set for part of this period, so late
                            days and missed clock-ins may be
                            under-counted.</span
                        >
                    </p>
                    <dl
                        v-if="appraisal.summary"
                        class="mt-1 divide-y divide-border/60 border-t border-border/60 text-sm"
                    >
                        <div class="flex justify-between gap-2 py-1.5">
                            <dt>Late days</dt>
                            <dd class="tabular-nums">
                                {{
                                    appraisal.summary.late === 0
                                        ? '0'
                                        : `${appraisal.summary.late} (${hours(appraisal.summary.lateMinutes)})`
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2 py-1.5">
                            <dt>No clock-in</dt>
                            <dd class="tabular-nums">
                                {{ appraisal.summary.noClockIn }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2 py-1.5">
                            <dt>No clock-out</dt>
                            <dd class="tabular-nums">
                                {{ appraisal.summary.noClockOut }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2 py-1.5">
                            <dt>Approved leave</dt>
                            <dd class="text-right tabular-nums">
                                {{
                                    appraisal.summary.leaveDays === null
                                        ? 'Cannot be counted (working days not set up)'
                                        : `${appraisal.summary.leaveDays} days`
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2 py-1.5">
                            <dt>Approved overtime</dt>
                            <dd class="tabular-nums">
                                {{ hours(appraisal.summary.overtimeMinutes) }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <div class="flex min-w-0 flex-col gap-4 max-lg:order-3">
                <!-- Ratings -->
                <section aria-labelledby="ratings-title" :class="CARD">
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"
                    >
                        <h2 id="ratings-title" class="text-sm font-semibold">
                            Ratings
                        </h2>
                        <p
                            class="text-sm text-muted-foreground"
                            data-test="rating-scale"
                        >
                            <span class="font-medium text-foreground"
                                >1 lowest · 5 highest</span
                            >. Each criterion stands on its own; KPJaya adds no
                            total and no ranking.
                        </p>
                    </div>
                    <form
                        class="flex flex-col"
                        data-test="appraisal-ratings"
                        @submit.prevent="confirmSend = true"
                    >
                        <fieldset
                            v-for="(c, i) in appraisal.criteria"
                            :key="i"
                            class="flex flex-col gap-2 border-t border-border/60 py-3.5"
                            :aria-describedby="
                                c.description ? `crit-help-${i}` : undefined
                            "
                        >
                            <legend class="sr-only">{{ c.title }}</legend>
                            <div
                                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2"
                            >
                                <div class="min-w-0">
                                    <p class="font-medium" aria-hidden="true">
                                        {{ i + 1 }}. {{ c.title }}
                                    </p>
                                    <p
                                        v-if="c.description"
                                        :id="`crit-help-${i}`"
                                        class="text-sm text-muted-foreground"
                                    >
                                        {{ c.description }}
                                    </p>
                                </div>
                                <div
                                    v-if="appraisal.can.edit"
                                    class="flex flex-wrap gap-1.5"
                                    role="radiogroup"
                                    :aria-label="`Rating for ${c.title}, 1 to 5`"
                                >
                                    <label
                                        v-for="n in 5"
                                        :key="n"
                                        class="flex min-h-11 min-w-11 cursor-pointer items-center justify-center gap-1 rounded-full bg-muted px-3 text-sm font-medium tabular-nums transition-colors hover:bg-accent has-[:checked]:bg-primary has-[:checked]:text-primary-foreground has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring has-[:focus-visible]:ring-offset-2 lg:min-h-9 lg:min-w-9"
                                    >
                                        <input
                                            v-model="form.ratings[i]!.rating"
                                            type="radio"
                                            :name="`rating-${i}`"
                                            :value="n"
                                            class="sr-only"
                                        />
                                        <Check
                                            v-if="form.ratings[i]!.rating === n"
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        {{ n }}
                                    </label>
                                </div>
                                <div
                                    v-else
                                    class="flex items-center gap-1.5"
                                    data-test="appraisal-rating"
                                >
                                    <span class="sr-only"
                                        >{{
                                            appraisal.ratings[i]?.rating ?? '–'
                                        }}
                                        of 5</span
                                    >
                                    <span
                                        v-for="n in 5"
                                        :key="n"
                                        class="flex size-9 items-center justify-center rounded-full text-sm font-medium tabular-nums"
                                        :class="
                                            appraisal.ratings[i]?.rating === n
                                                ? 'bg-primary text-primary-foreground'
                                                : 'bg-muted text-muted-foreground'
                                        "
                                        aria-hidden="true"
                                        >{{ n }}</span
                                    >
                                </div>
                            </div>
                            <template v-if="appraisal.can.edit">
                                <InputError
                                    :message="errors[`ratings.${i}.rating`]"
                                />
                                <Label :for="`rating-comment-${i}`"
                                    >Comment (optional)</Label
                                >
                                <textarea
                                    :id="`rating-comment-${i}`"
                                    v-model="form.ratings[i]!.comment"
                                    rows="2"
                                    maxlength="500"
                                    :class="textareaClass"
                                    :aria-invalid="
                                        errors[`ratings.${i}.comment`]
                                            ? 'true'
                                            : undefined
                                    "
                                ></textarea>
                                <InputError
                                    :message="errors[`ratings.${i}.comment`]"
                                />
                            </template>
                            <p
                                v-else-if="appraisal.ratings[i]?.comment"
                                class="rounded-2xl bg-muted px-3.5 py-2.5 text-sm break-words whitespace-pre-wrap"
                            >
                                {{ appraisal.ratings[i]?.comment }}
                            </p>
                        </fieldset>
                        <div
                            v-if="appraisal.can.edit"
                            class="flex flex-wrap items-center gap-2 border-t border-border/60 pt-3.5"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="form.processing"
                                data-test="appraisal-save-draft"
                                @click="submit(false)"
                            >
                                Save draft
                            </Button>
                            <Button
                                type="submit"
                                class="max-lg:min-h-11"
                                :disabled="form.processing || unrated > 0"
                                :aria-describedby="
                                    unrated > 0 ? 'send-hint' : undefined
                                "
                                data-test="appraisal-send"
                                >Send to {{ appraisal.person }}</Button
                            >
                            <span
                                v-if="unrated > 0"
                                id="send-hint"
                                class="text-sm text-muted-foreground"
                                >Rate every criterion first ({{
                                    unrated
                                }}
                                left).</span
                            >
                        </div>
                    </form>
                </section>

                <!-- The person's comment -->
                <section
                    v-if="appraisal.status !== 'draft'"
                    aria-labelledby="staff-comment-title"
                    :class="CARD"
                    data-test="appraisal-staff-comment"
                >
                    <h2 id="staff-comment-title" class="text-sm font-semibold">
                        {{
                            appraisal.own
                                ? 'Your comment'
                                : `${appraisal.person}'s comment`
                        }}
                    </h2>
                    <p
                        v-if="appraisal.staffComment"
                        class="text-sm break-words whitespace-pre-wrap"
                    >
                        {{ appraisal.staffComment }}
                        <span class="block text-xs text-muted-foreground"
                            >Added {{ appraisal.staffCommentedOn }}</span
                        >
                    </p>
                    <form
                        v-else-if="appraisal.can.comment"
                        class="flex flex-col gap-2"
                        @submit.prevent="sendComment"
                    >
                        <Label for="staff-comment"
                            >Add your comment (optional, once)</Label
                        >
                        <textarea
                            id="staff-comment"
                            v-model="comment.text"
                            rows="4"
                            :maxlength="appraisal.maxComment"
                            :class="textareaClass"
                            aria-describedby="staff-comment-help"
                            :aria-invalid="errors.comment ? 'true' : undefined"
                        ></textarea>
                        <p
                            id="staff-comment-help"
                            class="text-xs text-muted-foreground"
                        >
                            {{ comment.text.length }} of
                            {{ appraisal.maxComment }} characters. It cannot be
                            changed after you send it.
                        </p>
                        <InputError :message="errors.comment" />
                        <Button
                            type="submit"
                            class="self-start max-lg:min-h-11"
                            :disabled="
                                comment.processing || !comment.text.trim()
                            "
                            data-test="appraisal-comment"
                        >
                            {{ comment.processing ? 'Saving…' : 'Add comment' }}
                        </Button>
                    </form>
                    <p v-else class="text-sm text-muted-foreground">
                        No comment.
                    </p>
                </section>
            </div>
        </div>
    </div>
    <OperationalConfirmDialog
        :open="confirmSend"
        title="Send this appraisal?"
        description="The ratings and comments can no longer be changed, and the summary is frozen. The staff member can read it and add a comment."
        :hero="{
            label: 'Appraisal',
            value: appraisal.person,
            detail: appraisal.cycle.name,
        }"
        confirm-label="Send"
        processing-label="Sending…"
        :processing="form.processing"
        @update:open="(v: boolean) => (confirmSend = v)"
        @confirm="submit(true)"
    />
    <OperationalConfirmDialog
        :open="confirmSignOff"
        title="Sign this appraisal off?"
        :description="
            (appraisal.ratedByYou
                ? 'You rated this appraisal, so it will show as signed off by the same person. '
                : '') +
            (appraisal.staffComment
                ? 'It no longer changes after this.'
                : 'The staff member has not commented yet. After sign-off they can no longer add a comment, and the appraisal no longer changes.')
        "
        :hero="{
            label: 'Appraisal',
            value: appraisal.person,
            detail: appraisal.cycle.name,
        }"
        confirm-label="Sign off"
        cancel-label="Not yet"
        processing-label="Signing off…"
        :processing="signBusy"
        :error="failure"
        @update:open="(v: boolean) => (confirmSignOff = v)"
        @confirm="signOff"
    />
</template>

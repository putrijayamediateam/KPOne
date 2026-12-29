<script setup lang="ts">
// HR-10b one appraisal, as the pop-up on /hr/appraisals and at its own address /hr/appraisals/{id}: the manager rates
// each criterion 1 to 5 with a comment and sends it; the person reads it and may add one comment; a Director signs it
// off. The attendance summary is read only (live while a draft, frozen once sent). No total score. One job at a time
// (owner pick A, 29 Dec 2026).
import { Head } from '@inertiajs/vue3';
import { AlertTriangle, Check } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import StepLine from '@/components/hr/StepLine.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { ErrorState } from '@/components/ui/state';
import { useAppraisalPage } from '@/composables/hr/useAppraisalPage';
import type { AppraisalPageProps } from '@/composables/hr/useAppraisalPage';
import { HR_NOTE } from '@/lib/hr-ui';

const props = defineProps<AppraisalPageProps & { inList?: boolean }>();
const {
    errors,
    failure,
    leave,
    dirty,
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

// The one-Director case reads 'signed off by the same person' (owner, 11 Nov 2026).
const signedBySame = computed(() => {
    const appraisal = props.appraisal;

    return Boolean(appraisal.signedOffBy && appraisal.sameSigner);
});
// The four steps, from what the server already sends.
const steps = computed(() => {
    const a = props.appraisal;

    return [
        { name: 'Rated', when: a.appraiser },
        { name: 'Sent', when: a.sentOn },
        {
            name: 'Comment',
            when: a.staffComment
                ? a.staffCommentedOn
                : a.status === 'signed_off'
                  ? 'None'
                  : null,
        },
        { name: 'Signed off', when: a.signedOffOn },
    ];
});
const at = computed(() => {
    const a = props.appraisal;

    return a.status === 'draft'
        ? 0
        : a.status === 'signed_off'
          ? 4
          : a.staffComment
            ? 3
            : 2;
});
const part = ref('ratings');
const parts = computed(() => [
    { value: 'ratings', label: 'Ratings' },
    { value: 'summary', label: 'Attendance' },
    ...(props.appraisal.status === 'draft'
        ? []
        : [{ value: 'comment', label: 'Comment' }]),
]);
// Closing with something typed asks first.
const confirmLeave = ref(false);
const askLeave = () => (dirty.value ? (confirmLeave.value = true) : leave());
const asking = computed(
    () => confirmSend.value || confirmSignOff.value || confirmLeave.value,
);
</script>

<template>
    <template v-if="!inList">
        <Head :title="`Appraisal · ${appraisal.person}`" />
        <ConductHead title="Appraisals" current="appraisals"
            >Each criterion is rated from 1 to 5. No total and no
            ranking.</ConductHead
        >
    </template>
    <HrFormDialog
        :open="!asking"
        title="Appraisal"
        :hero="{
            label: appraisal.cycle.name,
            value: appraisal.person,
            detail: appraisal.cycle.period,
        }"
        width="sm:max-w-[680px]"
        data-test="hr-appraisal"
        @update:open="(v: boolean) => !v && !asking && askLeave()"
    >
        <template #hero>
            <p class="mt-2">
                <span
                    class="rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold"
                    >{{ appraisal.statusLabel }}</span
                >
            </p>
        </template>
        <template #top>
            <ErrorState v-if="failure" :message="failure" />
            <StepLine :steps="steps" :at="at" data-test="appraisal-steps" />
            <PolicyTabs
                v-model="part"
                :options="parts"
                label="Appraisal"
                remember="hr-appraisal-part"
                class="!w-full [&>button]:flex-1 [&>button]:justify-center"
                data-test="appraisal-parts"
            />
        </template>

        <p
            v-if="!appraisal.own && appraisal.signOffFrom"
            :class="HR_NOTE"
            data-test="appraisal-sign-off-wait"
        >
            {{ appraisal.person }} has {{ appraisal.commentDays }} days to
            comment. A Director can sign off once they comment, or from
            {{ appraisal.signOffFrom }}.
        </p>
        <p v-if="signedBySame" :class="HR_NOTE">
            Rated and signed off by the same person on
            {{ appraisal.signedOffOn }}.
        </p>
        <p
            v-else-if="appraisal.signedOffBy"
            class="text-[13px] text-muted-foreground"
        >
            Signed off by {{ appraisal.signedOffBy }}.
        </p>

        <!-- Ratings -->
        <div v-if="part === 'ratings'" class="flex flex-col gap-3">
            <p
                class="text-[13px] text-muted-foreground"
                data-test="rating-scale"
            >
                <span class="font-medium text-foreground"
                    >1 lowest · 5 highest</span
                >. Each criterion stands on its own; there is no total and no
                ranking.
            </p>
            <form
                id="appraisal-form"
                class="flex flex-col"
                data-test="appraisal-ratings"
                @submit.prevent="confirmSend = true"
            >
                <fieldset
                    v-for="(c, i) in appraisal.criteria"
                    :key="i"
                    class="flex flex-col gap-2 border-t border-border/60 py-3.5 first:border-t-0 first:pt-0"
                    :aria-describedby="
                        c.description ? `crit-help-${i}` : undefined
                    "
                >
                    <legend class="sr-only">{{ c.title }}</legend>
                    <div
                        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2"
                    >
                        <div class="min-w-0">
                            <p
                                class="text-[14.5px] font-semibold"
                                aria-hidden="true"
                            >
                                {{ i + 1 }}. {{ c.title }}
                            </p>
                            <p
                                v-if="c.description"
                                :id="`crit-help-${i}`"
                                class="text-[13px] text-muted-foreground"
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
                                >{{ appraisal.ratings[i]?.rating ?? '–' }} of
                                5</span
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
                        <InputError :message="errors[`ratings.${i}.rating`]" />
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
                        <InputError :message="errors[`ratings.${i}.comment`]" />
                    </template>
                    <p
                        v-else-if="appraisal.ratings[i]?.comment"
                        class="rounded-2xl bg-muted px-3.5 py-2.5 text-sm break-words whitespace-pre-wrap"
                    >
                        {{ appraisal.ratings[i]?.comment }}
                    </p>
                </fieldset>
            </form>
            <p
                v-if="appraisal.can.edit && unrated > 0"
                id="send-hint"
                :class="HR_NOTE"
            >
                Rate every criterion first ({{ unrated }} left).
            </p>
        </div>

        <!-- Read-only summary for the cycle's dates -->
        <section
            v-else-if="part === 'summary'"
            aria-labelledby="summary-title"
            class="flex flex-col gap-3"
            data-test="appraisal-summary"
        >
            <div>
                <h3 id="summary-title" class="text-[14.5px] font-semibold">
                    Attendance, leave and overtime in this period
                </h3>
                <p class="text-[13px] text-muted-foreground">
                    {{
                        appraisal.summaryLive
                            ? 'Current figures. They are fixed when the appraisal is sent.'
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
                        rules were not set for part of this period, so late days
                        and missed clock-ins may be under-counted.</span
                    >
                </p>
            </div>
            <dl
                v-if="appraisal.summary"
                class="divide-y divide-border/60 border-y border-border/60 text-[14px]"
            >
                <div class="flex justify-between gap-2 py-2">
                    <dt>Late days</dt>
                    <dd class="tabular-nums">
                        {{
                            appraisal.summary.late === 0
                                ? '0'
                                : `${appraisal.summary.late} (${hours(appraisal.summary.lateMinutes)})`
                        }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2 py-2">
                    <dt>No clock-in</dt>
                    <dd class="tabular-nums">
                        {{ appraisal.summary.noClockIn }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2 py-2">
                    <dt>No clock-out</dt>
                    <dd class="tabular-nums">
                        {{ appraisal.summary.noClockOut }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2 py-2">
                    <dt>Approved leave</dt>
                    <dd class="text-right tabular-nums">
                        {{
                            appraisal.summary.leaveDays === null
                                ? 'Cannot be counted (working days not set up)'
                                : `${appraisal.summary.leaveDays} ${appraisal.summary.leaveDays === 1 ? 'day' : 'days'}`
                        }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2 py-2">
                    <dt>Approved overtime</dt>
                    <dd class="tabular-nums">
                        {{ hours(appraisal.summary.overtimeMinutes) }}
                    </dd>
                </div>
            </dl>
        </section>

        <!-- The person's comment -->
        <section
            v-else
            aria-labelledby="staff-comment-title"
            data-test="appraisal-staff-comment"
        >
            <h3 id="staff-comment-title" class="text-[14.5px] font-semibold">
                {{
                    appraisal.own
                        ? 'Your comment'
                        : `${appraisal.person}'s comment`
                }}
            </h3>
            <p
                v-if="appraisal.staffComment"
                class="mt-1 text-[14px] break-words whitespace-pre-wrap"
            >
                {{ appraisal.staffComment }}
                <span class="block text-[12.5px] text-muted-foreground"
                    >Added {{ appraisal.staffCommentedOn }}</span
                >
            </p>
            <form
                v-else-if="appraisal.can.comment"
                id="appraisal-comment-form"
                class="mt-2 grid gap-1.5"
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
                    class="text-[12.5px] text-muted-foreground"
                >
                    {{ comment.text.length }} of
                    {{ appraisal.maxComment }} characters. It cannot be changed
                    after you send it.
                </p>
                <InputError :message="errors.comment" />
            </form>
            <p v-else class="mt-1 text-[13px] text-muted-foreground">
                No comment.
            </p>
        </section>

        <template #foot>
            <Button variant="outline" @click="askLeave">Close</Button>
            <template v-if="appraisal.can.edit">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    data-test="appraisal-save-draft"
                    @click="submit(false)"
                    >Save draft</Button
                >
                <Button
                    :disabled="form.processing || unrated > 0"
                    :aria-describedby="unrated > 0 ? 'send-hint' : undefined"
                    :aria-label="`Send to ${appraisal.person}`"
                    data-test="appraisal-send"
                    @click="confirmSend = true"
                    >Send to staff</Button
                >
            </template>
            <Button
                v-if="appraisal.can.signOff"
                data-test="appraisal-sign-off"
                @click="confirmSignOff = true"
                >Sign off</Button
            >
            <Button
                v-if="appraisal.can.comment && part !== 'comment'"
                @click="part = 'comment'"
                >Add your comment</Button
            >
            <Button
                v-else-if="appraisal.can.comment"
                type="submit"
                form="appraisal-comment-form"
                :disabled="comment.processing || !comment.text.trim()"
                data-test="appraisal-comment"
                >{{ comment.processing ? 'Saving…' : 'Send comment' }}</Button
            >
        </template>
    </HrFormDialog>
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

    <OperationalConfirmDialog
        :open="confirmLeave"
        title="Close without saving?"
        description="Changes that are not saved will be lost."
        :hero="{
            label: 'Appraisal',
            value: appraisal.person,
            detail: appraisal.cycle.name,
        }"
        destructive
        confirm-label="Close without saving"
        cancel-label="Go back"
        @update:open="(v: boolean) => (confirmLeave = v)"
        @confirm="leave"
    />
</template>

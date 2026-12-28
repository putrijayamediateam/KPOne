<script setup lang="ts">
// HR-16a location check card (Director only). Off by default at every branch and on at one branch at a time. The
// centre is the branch's own point (pre-filled from its public location), never a person's. A change is a new version,
// so staff read the consent text again before their next press.
import { MapPin } from '@lucide/vue';
import { ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { StatusBadge } from '@/components/ui/status';
import { Textarea } from '@/components/ui/textarea';
import { useLocationCheckSettings } from '@/composables/hr/useLocationCheckSettings';
import { HR_NOTE, HR_ROW } from '@/lib/hr-ui';
import type { LocationCheckCard } from './types';

const props = defineProps<{ card: LocationCheckCard }>();

const { errors, form, branch, fill, blockedBy, put } =
    useLocationCheckSettings(props);

const open = ref(false);
const change = (branchId: number) => {
    form.branchId = String(branchId);
    fill();
    open.value = true;
};
// One pop-up at a time: the form closes before it asks.
const turnOff = () => {
    open.value = false;
    form.confirmOff = true;
};
</script>

<template>
    <PolicyCard
        title="Location check at clock-in"
        sub="On at one branch at a time. A press there keeps only inside, outside or not available, with how accurate the reading was. Nobody's location is stored, and a refusal never stops a clock-in."
        data-test="location-check-settings"
    >
        <PolicyTable
            caption="Location check by branch"
            :heads="['Branch', 'Status', '']"
            :widths="['', 'w-[45%]', 'w-24']"
            data-test="location-check-status"
        >
            <tr v-for="b in card.branches" :key="b.id">
                <th scope="row">{{ b.name }}</th>
                <td>
                    <StatusBadge
                        :status="b.enabled ? 'on' : 'off'"
                        :label="
                            b.enabled
                                ? `On since ${b.since}, ${b.radiusMetres} m`
                                : 'Off'
                        "
                        :tone="b.enabled ? 'accent' : 'neutral'"
                    />
                </td>
                <td>
                    <button
                        type="button"
                        :class="HR_ROW.blue"
                        :aria-label="`Change ${b.name}`"
                        @click="change(b.id)"
                    >
                        Change
                    </button>
                </td>
            </tr>
        </PolicyTable>
        <p :class="HR_NOTE">
            Synthetic data only until the PDPA review. The consent text is a
            draft for that review with the Data Protection Officer.
        </p>
        <HrFormDialog
            v-model:open="open"
            title="Location check"
            :hero="{
                label: 'Branch',
                value: branch?.name,
                detail: branch?.enabled ? `On since ${branch.since}` : 'Off',
            }"
        >
            <form
                id="location-check-form"
                class="grid gap-4"
                @submit.prevent="put(true, () => (open = false))"
            >
                <InputError :message="errors.branch_id" />
                <p
                    v-if="blockedBy"
                    class="text-sm text-muted-foreground"
                    data-test="location-check-blocked"
                >
                    It is on at {{ blockedBy.name }}. Turn it off there first:
                    it runs at one branch at a time.
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="location-check-lat">Branch latitude</Label>
                        <Input
                            id="location-check-lat"
                            v-model="form.centreLat"
                            inputmode="decimal"
                            aria-describedby="location-check-centre-help"
                        />
                        <InputError :message="errors.centre_lat" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="location-check-lng">Branch longitude</Label>
                        <Input
                            id="location-check-lng"
                            v-model="form.centreLng"
                            inputmode="decimal"
                            aria-describedby="location-check-centre-help"
                        />
                        <InputError :message="errors.centre_lng" />
                    </div>
                </div>
                <p
                    id="location-check-centre-help"
                    class="-mt-2 text-xs text-muted-foreground"
                >
                    The branch's own point, filled in from its public location
                    where one is set. It is not anyone's location.
                </p>
                <div class="grid gap-2">
                    <Label for="location-check-radius">Radius (metres)</Label>
                    <Input
                        id="location-check-radius"
                        v-model="form.radius"
                        inputmode="numeric"
                        aria-describedby="location-check-radius-help"
                    />
                    <p
                        id="location-check-radius-help"
                        class="text-xs text-muted-foreground"
                    >
                        From 25 to 2,000 m. KPJaya suggests
                        {{ card.suggestedRadius }} m; indoor readings can be
                        rough.
                    </p>
                    <InputError :message="errors.radius_metres" />
                </div>
                <div class="grid gap-2">
                    <Label for="location-check-consent-en"
                        >Consent text (English)</Label
                    >
                    <Textarea
                        id="location-check-consent-en"
                        v-model="form.consentEn"
                        rows="11"
                        maxlength="2000"
                    />
                    <InputError :message="errors.consent_en" />
                </div>
                <div class="grid gap-2">
                    <Label for="location-check-consent-bm"
                        >Consent text (Bahasa Melayu)</Label
                    >
                    <Textarea
                        id="location-check-consent-bm"
                        v-model="form.consentBm"
                        rows="11"
                        maxlength="2000"
                        lang="ms"
                    />
                    <InputError :message="errors.consent_bm" />
                </div>
                <p class="text-xs text-muted-foreground">
                    Saving a change asks staff to read the consent text again
                    before their next press.
                </p>
                <InputError :message="errors.enabled" />
            </form>
            <template #foot>
                <Button
                    v-if="branch?.enabled"
                    type="button"
                    variant="outline"
                    data-test="location-check-off"
                    @click="turnOff"
                    >Turn off</Button
                >
                <Button
                    v-else
                    type="button"
                    variant="outline"
                    @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="location-check-form"
                    :disabled="form.processing || !!blockedBy"
                    data-test="location-check-save"
                    >{{
                        form.processing
                            ? 'Saving…'
                            : branch?.enabled
                              ? 'Save changes'
                              : 'Turn on at this branch'
                    }}</Button
                >
            </template>
        </HrFormDialog>
        <OperationalConfirmDialog
            v-model:open="form.confirmOff"
            title="Turn off the location check?"
            description="Presses there stop keeping a location result. Earlier results stay on Review."
            :hero="{
                label: 'Branch',
                value: branch?.name,
                detail: 'Location check at clock-in',
            }"
            confirm-label="Turn off"
            processing-label="Turning off…"
            :processing="form.processing"
            @confirm="put(false)"
        >
            <template #icon>
                <MapPin class="size-5" />
            </template>
        </OperationalConfirmDialog>
    </PolicyCard>
</template>

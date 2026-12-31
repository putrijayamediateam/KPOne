<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    ChevronDown,
    LoaderCircle,
    LockOpen,
    Plus,
    Search,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import ClinicPhraseMenu from '@/components/clinical/ClinicPhraseMenu.vue';
import OrderChoiceRow from '@/components/clinical/OrderChoiceRow.vue';
import InputError from '@/components/InputError.vue';
import PanelMedicineWarnings from '@/components/PanelMedicineWarnings.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { usePanelMedicineWarnings } from '@/composables/usePanelMedicineWarnings';
import { requestJson } from '@/lib/json-client';
import { formatDate } from '@/lib/presentation';
import { quantityProblem } from '@/lib/quantity-check';
import { treatmentSaveButtonVariant } from '@/lib/r1c2-presentation';
import { INDICATION_LABEL_LIMIT, prefillTexts } from '@/lib/treatment-prefill';
import type {
    ClinicalAllergySafety,
    ClinicPhrase,
    PhraseLanguage,
    TreatmentPlanPage,
} from '@/types/clinical';

const props = defineProps<{
    visitNumber: string;
    patientName: string;
    queueNumber: string;
    branchId: number;
    plan: TreatmentPlanPage;
    visitVersion: number;
    queueVersion: number;
    encounterVersion: number;
    allergies: ClinicalAllergySafety | null;
}>();
// Q-14: the Complete button only asks; Clinical/Show.vue decides whether unsaved clinical work needs a choice first, then calls
// the exposed openComplete(). There is no local way to open the dialog, so the guard cannot be bypassed.
defineEmits<{ 'request-complete': [] }>();
const sendOpen = ref(false);
// After the plan is saved the service dispositions are cleared (the services may have changed), so the doctor confirms each again.
const servicesReset = ref(false);
const sendForm = useForm({
    expected_branch_id: props.branchId,
    lock_version: props.plan.lockVersion,
    visit_lock_version: props.visitVersion,
    queue_lock_version: props.queueVersion,
    encounter_lock_version: props.encounterVersion,
    service_deliveries: props.plan.services.map((service) => ({
        order_public_id: service.publicId,
        disposition: '',
        quantity_performed: '',
    })),
});
const sendToDispensary = () => {
    sendForm.lock_version = props.plan.lockVersion;
    sendForm.visit_lock_version = props.visitVersion;
    sendForm.queue_lock_version = props.queueVersion;
    sendForm.encounter_lock_version = props.encounterVersion;
    sendForm.service_deliveries = sendForm.service_deliveries.map((row) => ({
        ...row,
        quantity_performed:
            row.disposition === 'not_performed' ? '0' : row.quantity_performed,
    }));
    sendForm.post(
        `/visits/${props.visitNumber}/encounter/complete-consultation`,
        { preserveScroll: true, onSuccess: () => (sendOpen.value = false) },
    );
};
watch(
    () => props.plan.services,
    (services) => {
        servicesReset.value = sendForm.service_deliveries.some(
            (row) => row.disposition !== '',
        );
        sendForm.service_deliveries = services.map((service) => ({
            order_public_id: service.publicId,
            disposition: '',
            quantity_performed: '',
        }));
    },
);
watch(sendOpen, (open) => {
    if (!open) {
        servicesReset.value = false;
    }
});
const reopenForm = useForm({
    expected_branch_id: props.branchId,
    visit_lock_version: props.visitVersion,
    checkout_lock_version: props.plan.checkout?.lockVersion ?? 0,
});
const reopenCheckout = () => {
    reopenForm.visit_lock_version = props.visitVersion;
    reopenForm.checkout_lock_version = props.plan.checkout?.lockVersion ?? 0;
    reopenForm.post(`/visits/${props.visitNumber}/encounter/reopen-checkout`, {
        preserveScroll: true,
    });
};

type MedicineSearch = {
    publicId: string;
    code: string;
    displayName: string;
    strength: string | null;
    dosageForm: string | null;
    unit: string;
    // Catalogue defaults a new order row starts from (the doctor can change all of them).
    usualQuantity?: string | null;
    defaultDosageAmount?: string | null;
    defaultDosageUnit?: string | null;
    defaultFrequency?: string | null;
    defaultDuration?: string | null;
    defaultInstruction?: string | null;
    defaultPrecaution?: string | null;
    defaultIndication?: string | null;
    // Search only: what this branch's dispensary can give now and the expiry that goes out first. Null: no stock link.
    inStock?: number | null;
    firstExpiry?: string | null;
};
type ServiceSearch = {
    publicId: string;
    code: string;
    displayName: string;
    unit: string;
};

const customChoice = '__custom';
// Presentation state is separate from the persisted treatment draft.
const expandedOrders = ref<Record<string, boolean>>({});
// Rows added in this session that started from catalogue defaults; the note goes once the row is saved.
const prefilledOrders = ref<Record<string, { indicationTooLong: boolean }>>({});
const orderKey = (item: {
    public_id: string | null;
    catalogue_public_id: string | null;
}) => item.public_id ?? item.catalogue_public_id ?? '';
// Owner pick B (24 Dec 2026): a medicine's Edit opens a small centred pop-up; Cancel puts the line back as it was.
const editSnapshots: Record<string, string> = {};
const toggleOrder = (item: {
    public_id: string | null;
    catalogue_public_id: string | null;
}) => {
    const key = orderKey(item);

    if (!expandedOrders.value[key]) {
        editSnapshots[key] = JSON.stringify(item);
    }

    expandedOrders.value[key] = !expandedOrders.value[key];
};
const dosageUnits = ['tablet', 'capsule', 'mL', 'drop', 'puff', 'sachet'];
const frequencyPresets = [
    'Once daily',
    'Twice daily',
    'Three times daily',
    'Four times daily',
];
const durationUnits = ['day', 'week', 'month'];
const routePresets = ['Oral', 'Topical', 'Inhaled'];
const selectOptions = (values: string[], emptyLabel: string, custom = true) => [
    { value: '', label: emptyLabel },
    ...values.map((value) => ({ value, label: value })),
    ...(custom ? [{ value: customChoice, label: 'Custom / Other' }] : []),
];
const dosageUnitOptions = selectOptions(dosageUnits, 'Unit');
const durationUnitOptions = [
    { value: '', label: 'Unit' },
    ...durationUnits.map((value) => ({ value, label: `${value}(s)` })),
    { value: customChoice, label: 'Custom / Other' },
];
const dispositionOptions = [
    { value: '', label: 'Confirm disposition' },
    { value: 'performed', label: 'Performed' },
    { value: 'not_performed', label: 'Not performed' },
];

type AmountUnitComposer = {
    mode: 'structured' | 'custom';
    amount: string | number | null | undefined;
    unit: string;
    custom: string;
};

type MedicineFormRow = {
    public_id: string | null;
    catalogue_public_id: string | null;
    // PKG-4a: the package this order is added with; kept by the order once saved.
    package_public_id: string | null;
    package_name: string | null;
    quantity_ordered: string;
    dosage: string;
    frequency: string;
    duration: string;
    route: string;
    administration_instruction: string;
    indication: string;
    precaution: string;
    display_name: string;
    code: string;
    unit: string;
    strength: string | null;
    dosage_composer: AmountUnitComposer;
    frequency_choice: string;
    frequency_custom: string;
    duration_composer: AmountUnitComposer;
    route_choice: string;
    route_custom: string;
};

type ServiceFormRow = {
    public_id: string | null;
    catalogue_public_id: string | null;
    package_public_id: string | null;
    package_name: string | null;
    quantity_ordered: string;
    clinical_instruction: string;
    display_name: string;
    code: string;
    unit: string;
};

const canonicalUnit = (value: string, units: string[]) =>
    units.find((unit) => unit.toLowerCase() === value.toLowerCase()) ?? null;

const parseAmountUnit = (
    value: string,
    units: string[],
    plural = false,
): AmountUnitComposer => {
    const trimmed = value.trim();
    const match = trimmed.match(/^(\d+(?:\.\d+)?)\s+(.+)$/);

    if (match) {
        const rawUnit = plural ? match[2].replace(/s$/i, '') : match[2];
        const unit = canonicalUnit(rawUnit, units);

        if (unit) {
            return {
                mode: 'structured',
                amount: match[1],
                unit,
                custom: '',
            };
        }
    }

    return trimmed
        ? { mode: 'custom', amount: '', unit: '', custom: trimmed }
        : { mode: 'structured', amount: '', unit: '', custom: '' };
};

// Vue number inputs emit numbers; clearing them may emit an empty/null value.
// Preserve text rather than parsing a numeric prefix or substituting a default.
const normalizeAmount = (
    value: AmountUnitComposer['amount'],
): string | null => {
    if (value === null || value === undefined) {
        return '';
    }

    if (typeof value === 'number') {
        return Number.isFinite(value) ? String(value) : null;
    }

    return value.trim();
};
// UI-P0-8 (S-02): checks shown beside the box as the doctor types. Quantities mirror SaveTreatmentPlanRequest
// (numeric, up to 3 decimals, at least 0.001); a structured dose or duration amount must be a number above 0.
const ZERO_QUANTITY = 'Enter more than 0.';
const orderedQuantityProblem = (value: unknown) =>
    quantityProblem(
        value === null || value === undefined ? '' : String(value),
        ZERO_QUANTITY,
    );
const composerAmountProblem = (composer: AmountUnitComposer) => {
    if (composer.mode !== 'structured') {
        return '';
    }

    const amount = normalizeAmount(composer.amount);

    if (amount === null) {
        return 'Enter a number, or use Custom text.';
    }

    return amount !== '' && !(Number(amount) > 0) ? 'Enter more than 0.' : '';
};
const planProblem = () =>
    [
        ...form.medicines.flatMap((row) => [
            orderedQuantityProblem(row.quantity_ordered),
            composerAmountProblem(row.dosage_composer),
            composerAmountProblem(row.duration_composer),
        ]),
        ...form.services.map((row) =>
            orderedQuantityProblem(row.quantity_ordered),
        ),
    ].some((problem) => problem !== '');
const composeAmountUnit = (composer: AmountUnitComposer, plural = false) => {
    if (composer.mode === 'custom') {
        return composer.custom.trim();
    }

    const amount = normalizeAmount(composer.amount);

    if (!amount || !composer.unit) {
        return '';
    }

    const suffix =
        plural && Number.parseFloat(amount) !== 1
            ? `${composer.unit}s`
            : composer.unit;

    return `${amount} ${suffix}`;
};

const selectValue = (value: string, presets: string[]) => {
    if (!value) {
        return { choice: '', custom: '' };
    }

    return presets.includes(value)
        ? { choice: value, custom: '' }
        : { choice: customChoice, custom: value };
};

const medicineRow = (
    item: TreatmentPlanPage['medicines'][number],
): MedicineFormRow => {
    const frequency = selectValue(item.frequency, frequencyPresets);
    const route = selectValue(item.route ?? '', routePresets);

    return {
        public_id: item.publicId,
        catalogue_public_id: null,
        quantity_ordered: item.quantityOrdered,
        dosage: item.dosage,
        frequency: item.frequency,
        duration: item.duration ?? '',
        route: item.route ?? '',
        administration_instruction: item.administrationInstruction ?? '',
        indication: item.indication ?? '',
        precaution: item.precaution ?? '',
        display_name: item.displayName,
        code: item.code,
        unit: item.unit,
        strength: item.strength,
        dosage_composer: parseAmountUnit(item.dosage, dosageUnits),
        frequency_choice: frequency.choice,
        frequency_custom: frequency.custom,
        duration_composer: parseAmountUnit(
            item.duration ?? '',
            durationUnits,
            true,
        ),
        route_choice: route.choice,
        route_custom: route.custom,
        package_public_id: item.packagePublicId,
        package_name: item.packageName,
    };
};

const serviceRow = (
    item: TreatmentPlanPage['services'][number],
): ServiceFormRow => ({
    public_id: item.publicId,
    catalogue_public_id: null,
    quantity_ordered: item.quantityOrdered,
    clinical_instruction: item.clinicalInstruction ?? '',
    display_name: item.displayName,
    code: item.code,
    unit: item.unit,
    package_public_id: item.packagePublicId,
    package_name: item.packageName,
});

const form = useForm({
    expected_branch_id: props.branchId,
    lock_version: props.plan.lockVersion,
    medicines: props.plan.medicines.map(medicineRow),
    services: props.plan.services.map(serviceRow),
});

// OH-06b: this panel is embedded in Clinical/Show.vue, whose Hold/Resume
// actions use `preserveState: true` (so a doctor's in-progress edits are
// never disturbed by a hold/resume click elsewhere on the page). That means
// this component is never remounted by those actions, so nothing re-seeded
// `form` (a `useForm()` instance seeded once from props at setup) from the
// fresh `plan` prop that DOES arrive with the hold/resume response - the
// treatment-plan draft (medicines/services) would silently drift from what
// the server actually holds, exactly the pattern fixed for the clinical
// note in Show.vue.
//
// Same safety rule: lock_version only ever moves together with the content
// it guards, in the same assignment, never on its own.
// - Clean form (no unsaved edits): safe to adopt the fresh values wholesale.
// - Dirty form (doctor mid-draft): never touch content or lock_version - the
//   next Save is left to fail safely at the backend (stale lock_version ->
//   rejected) instead of silently overwriting whatever changed elsewhere.
const recordDrifted = ref(false);

const adoptLatestRecord = () => {
    form.lock_version = props.plan.lockVersion;
    form.medicines = props.plan.medicines.map(medicineRow);
    form.services = props.plan.services.map(serviceRow);
    form.clearErrors();
    form.defaults();
    recordDrifted.value = false;
};

watch(
    () => props.plan.lockVersion,
    () => {
        if (form.isDirty) {
            recordDrifted.value = true;

            return;
        }

        adoptLatestRecord();
    },
);

const medicineQuery = ref('');
const serviceQuery = ref('');
// Page review 20 (owner, 8 Dec 2026, tab layout C): the searches open from "Add medicine" and "Add service" and close
// once a row is added, so the tab shows the plan, not two empty search boxes.
const addingMedicine = ref(false);
const addingService = ref(false);
const medicineInput = ref<HTMLInputElement | null>(null);
const serviceInput = ref<HTMLInputElement | null>(null);
const openSearch = (kind: 'medicines' | 'services') => {
    const adding = kind === 'medicines' ? addingMedicine : addingService;
    adding.value = !adding.value;

    if (!adding.value) {
        (kind === 'medicines' ? medicineResults : serviceResults).value = [];

        if (kind === 'medicines') {
            medicineQuery.value = '';
        }

        return;
    }

    void nextTick(() =>
        (kind === 'medicines' ? medicineInput : serviceInput).value?.focus(),
    );
};
// Closing the "+ Add" menu puts the cursor in the open search box, not back on the menu button.
const focusSearch = (event: Event) => {
    const box = addingMedicine.value
        ? medicineInput.value
        : addingService.value
          ? serviceInput.value
          : null;

    if (box) {
        event.preventDefault();
        box.focus();
    }
};
// The directions read as one sentence: "1 tablet, Three times daily, 5 days, Oral".
const directions = (item: {
    dosage: string;
    frequency: string;
    duration: string;
    route: string;
    administration_instruction: string;
}) =>
    [
        item.dosage,
        item.frequency,
        item.duration,
        item.route,
        item.administration_instruction,
    ]
        .filter(Boolean)
        .join(', ');
const medicineResults = ref<MedicineSearch[]>([]);
const serviceResults = ref<ServiceSearch[]>([]);
const searchingMedicine = ref(false);
const searchingService = ref(false);
const searchError = ref('');
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
const allergyReady = computed(
    () =>
        props.allergies !== null &&
        props.allergies.status !== 'unknown' &&
        props.allergies.encounterReview?.isCurrent === true,
);
// Demo Consultation: "10 tablet", not "10.000 tablet", on the row card. Display only; the saved value is unchanged.
const quantityLabel = (value: string | number | null | undefined) =>
    value === null || value === undefined || value === ''
        ? '—'
        : String(value).includes('.')
          ? String(value).replace(/\.?0+$/, '')
          : String(value);
const medicineSearchOpen = computed(() => allergyReady.value);
const formError = computed(() => {
    const errors = form.errors as Record<string, string>;

    return (
        searchError.value ||
        errors.lock_version ||
        errors.allergy_review ||
        errors.medicines ||
        errors.services ||
        Object.values(errors)[0] ||
        ''
    );
});

// Each search gets a number, so a slow answer to an earlier word never replaces a newer one.
let latestSearch = 0;
const search = async (kind: 'medicines' | 'services') => {
    const query =
        kind === 'medicines' ? medicineQuery.value : serviceQuery.value;
    const thisSearch = ++latestSearch;

    if (query.trim().length < 2) {
        return;
    }

    if (kind === 'medicines' && !medicineSearchOpen.value) {
        return;
    }

    if (kind === 'medicines') {
        searchingMedicine.value = true;
    } else {
        searchingService.value = true;
    }

    searchError.value = '';

    try {
        const response = await fetch(
            `/visits/${encodeURIComponent(props.visitNumber)}/encounter/treatment-plan/catalogue/${kind}/search`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    expected_branch_id: props.branchId,
                    query,
                }),
            },
        );
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message);
        }

        if (thisSearch !== latestSearch) {
            return;
        }

        if (kind === 'medicines') {
            medicineResults.value = payload.data;
            medicineSearched.value = query.trim();
        } else {
            serviceResults.value = payload.data;
        }
    } catch {
        if (thisSearch === latestSearch) {
            searchError.value = 'Catalogue search could not be completed.';
        }
    } finally {
        if (thisSearch === latestSearch) {
            searchingMedicine.value = false;
            searchingService.value = false;
        }
    }
};

// Medicine table (owner, 28 Dec 2026): results come while the doctor types, split by form, with this branch's stock and
// the earliest expiry. Dispensary already gives the earliest expiry first; the doctor only sees it here.
const medicineSearched = ref('');
const medicineForm = ref('');
let medicineTimer: ReturnType<typeof setTimeout> | undefined;
watch(medicineQuery, (query) => {
    clearTimeout(medicineTimer);

    if (query.trim().length < 2) {
        latestSearch++;
        searchingMedicine.value = false;
        medicineResults.value = [];
        medicineSearched.value = '';

        return;
    }

    medicineTimer = setTimeout(() => void search('medicines'), 350);
});
onBeforeUnmount(() => clearTimeout(medicineTimer));
const medicineForms = computed(() => {
    const counts = new Map<string, number>();

    for (const item of medicineResults.value) {
        const name = item.dosageForm?.trim() || 'Other';
        counts.set(name, (counts.get(name) ?? 0) + 1);
    }

    return [...counts].map(([name, count]) => ({ name, count }));
});
watch(medicineResults, () => (medicineForm.value = ''));
const medicineRows = computed(() =>
    medicineResults.value.filter(
        (item) =>
            !medicineForm.value ||
            (item.dosageForm?.trim() || 'Other') === medicineForm.value,
    ),
);
const inPlan = (item: MedicineSearch) =>
    form.medicines.some((row) => row.catalogue_public_id === item.publicId);
// The strength shows only when the name does not already say it.
const extraStrength = (item: MedicineSearch) =>
    item.strength &&
    !item.displayName
        .replace(/\s/g, '')
        .toLowerCase()
        .includes(item.strength.replace(/\s/g, '').toLowerCase())
        ? item.strength
        : '';
const expiresSoon = (date: string) =>
    new Date(`${date}T00:00:00+08:00`).getTime() - Date.now() <
    90 * 24 * 60 * 60 * 1000;

type PackageMark = { publicId: string; name: string } | null;
// PKG-4b (owner, 14 Dec 2026): a package is all or nothing. Giving less than it holds, or removing one of its items,
// bills every item at its own price, so the doctor is told before saving. Saved rows are matched by order, new rows
// by catalogue item.
type PackageExpectation = {
    packageName: string;
    id: string;
    name: string;
    quantity: string;
};
const addedPackageItems = ref<PackageExpectation[]>([]);
watch(
    () => props.plan,
    () => {
        addedPackageItems.value = [];
    },
);
// PNL-MED-3 (owner, 15 Dec 2026): the plan's medicines against the visit Panel's medicine list, checked as the doctor
// types. Warnings only, without item prices (PNL-26b). A Self-pay visit gets none.
const rowKey = (item: {
    public_id: string | null;
    catalogue_public_id: string | null;
}) => item.public_id ?? item.catalogue_public_id ?? '';
const panelCheck = usePanelMedicineWarnings(
    () =>
        `/visits/${encodeURIComponent(props.visitNumber)}/encounter/treatment-plan/panel-medicine-warnings`,
    () =>
        form.medicines.map((row) => ({
            key: rowKey(row),
            medicine:
                row.catalogue_public_id ??
                props.plan.medicines.find((m) => m.publicId === row.public_id)
                    ?.medicinePublicId,
            quantity: row.quantity_ordered,
        })),
    () => ({ expected_branch_id: props.branchId }),
);
const packageWarnings = computed(() => {
    const saved = [...props.plan.medicines, ...props.plan.services]
        .filter((item) => item.packageName && item.packageQuantity)
        .map((item) => ({
            packageName: item.packageName as string,
            id: item.publicId,
            name: item.displayName,
            quantity: item.packageQuantity as string,
        }));
    const rows = [...form.medicines, ...form.services];
    const problems = new Map<string, string[]>();

    for (const expected of [...saved, ...addedPackageItems.value]) {
        const row = rows.find(
            (candidate) =>
                (candidate.public_id ?? candidate.catalogue_public_id) ===
                expected.id,
        );
        const problem = !row
            ? `${expected.name} is removed`
            : Number(row.quantity_ordered || 0) < Number(expected.quantity)
              ? `${expected.name} is less than ${Number(expected.quantity)}`
              : null;

        if (problem) {
            problems.set(expected.packageName, [
                ...(problems.get(expected.packageName) ?? []),
                problem,
            ]);
        }
    }

    return [...problems].map(
        ([name, list]) =>
            `${name} will not apply: ${list.join(', ')}. Its items will be billed at their own prices.`,
    );
});
const addMedicine = (item: MedicineSearch, pack: PackageMark = null) => {
    if (
        form.medicines.some((row) => row.catalogue_public_id === item.publicId)
    ) {
        return;
    }

    const suggestedUnit = canonicalUnit(item.unit, dosageUnits) ?? '';
    const prefill = prefillTexts(item);
    const frequency = selectValue(prefill.frequency, frequencyPresets);
    const row: MedicineFormRow = {
        public_id: null,
        catalogue_public_id: item.publicId,
        package_public_id: pack?.publicId ?? null,
        package_name: pack?.name ?? null,
        quantity_ordered: prefill.quantity,
        dosage: '',
        frequency: '',
        duration: '',
        route: '',
        administration_instruction: prefill.instruction,
        indication: prefill.indication,
        precaution: prefill.precaution,
        display_name: item.displayName,
        code: item.code,
        unit: item.unit,
        strength: item.strength,
        // The same parsers a saved order goes through: a default that is not on a picker lands in its custom box.
        dosage_composer: prefill.dosage
            ? parseAmountUnit(prefill.dosage, dosageUnits)
            : {
                  mode: suggestedUnit ? 'structured' : 'custom',
                  amount: '',
                  unit: suggestedUnit,
                  custom: '',
              },
        frequency_choice: frequency.choice,
        frequency_custom: frequency.custom,
        duration_composer: parseAmountUnit(
            prefill.duration,
            durationUnits,
            true,
        ),
        route_choice: '',
        route_custom: '',
    };
    syncMedicine(row);
    form.medicines.push(row);

    if (prefill.usedDefaults) {
        prefilledOrders.value[item.publicId] = {
            indicationTooLong: prefill.indicationTooLong,
        };
    }

    medicineResults.value = [];
    medicineQuery.value = '';
    addingMedicine.value = false;
};
const cancelMedicineEdit = (item: MedicineFormRow) => {
    const key = orderKey(item);

    if (editSnapshots[key]) {
        Object.assign(item, JSON.parse(editSnapshots[key]));
    }

    expandedOrders.value[key] = false;
};
const saveMedicineEdit = (item: MedicineFormRow) => {
    if (!props.plan.canSave) {
        expandedOrders.value[orderKey(item)] = false;

        return;
    }

    const words = newWords(item);
    save(() => {
        expandedOrders.value[orderKey(item)] = false;
        void changePhrases('POST', '', { phrases: words });
    });
};
// Owner, 31 Dec 2026: the system's own words (Dosage, Frequency, Duration, Once daily). One tap for the common choices; each still writes the same fields the typed boxes write.
const DOSE_CHIPS = [
    { value: 0.5, label: '½' },
    { value: 1, label: '1' },
    { value: 2, label: '2' },
];
const FREQUENCY_CHIPS = [
    { value: 'Once daily', perDay: 1 },
    { value: 'Twice daily', perDay: 2 },
    { value: 'Three times daily', perDay: 3 },
    { value: 'Four times daily', perDay: 4 },
    { value: 'When needed', perDay: 0 },
];
const DAY_CHIPS = [3, 5, 7].map((value) => ({ value, label: `${value} days` }));
const sameLabel = (values: string[]) =>
    values.map((value) => ({ value, label: value }));
const FREQUENCY_OPTIONS = sameLabel(FREQUENCY_CHIPS.map((chip) => chip.value));
const INSTRUCTION_OPTIONS = sameLabel([
    'After meals',
    'Before meals',
    'When needed',
]);
const ROUTE_OPTIONS = sameLabel(routePresets);
const pickDose = (item: MedicineFormRow, amount: number) => {
    item.dosage_composer.mode = 'structured';
    item.dosage_composer.amount = amount;
    item.dosage_composer.unit ||= canonicalUnit(item.unit, dosageUnits) ?? '';
    syncMedicine(item);
};
const isDose = (item: MedicineFormRow, amount: number) =>
    item.dosage_composer.mode === 'structured' &&
    Number(item.dosage_composer.amount) === amount;
const pickFrequency = (item: MedicineFormRow, value: string) => {
    if (frequencyPresets.includes(value)) {
        item.frequency_choice = value;
    } else {
        item.frequency_choice = customChoice;
        item.frequency_custom = value;
    }

    syncMedicine(item);
};
const pickDays = (item: MedicineFormRow, days: number) => {
    if (isDays(item, days) && !typed.value[typedKey(item, 'duration')]) {
        return useStructuredDuration(item);
    }

    item.duration_composer.mode = 'structured';
    item.duration_composer.amount = days;
    item.duration_composer.unit = 'day';
    syncMedicine(item);
};
const isDays = (item: MedicineFormRow, days: number) =>
    item.duration_composer.mode === 'structured' &&
    item.duration_composer.unit === 'day' &&
    Number(item.duration_composer.amount) === days;
const pickInstruction = (item: MedicineFormRow, value: string) => {
    item.administration_instruction =
        item.administration_instruction === value &&
        !typed.value[typedKey(item, 'instruction')]
            ? ''
            : value;
};
const pickRoute = (item: MedicineFormRow, value: string) => {
    item.route_choice =
        item.route === value && !typed.value[typedKey(item, 'route')]
            ? ''
            : value;
    syncMedicine(item);
};
// SUG-2: the clinic's approved phrases, asked for once when a medicine pop-up first opens. A help, never a gate: if they
// cannot load, the quick choices and typing still work and the next opening asks again. Bahasa Melayu first, because the
// drug label is for the patient.
const phrases = ref<ClinicPhrase[] | null>(null);
// Rows where the doctor pressed "Others"; closed again with the pop-up.
const typed = ref<Record<string, boolean>>({});
const phraseLanguage = ref<PhraseLanguage>('ms');
const phrasesFor = (kind: ClinicPhrase['kind']) =>
    phrases.value?.filter((phrase) => phrase.kind === kind) ?? [];
watch(
    () => form.medicines.some((item) => expandedOrders.value[orderKey(item)]),
    async (open) => {
        if (!open) {
            typed.value = {};
        }

        if (!open || phrases.value) {
            return;
        }

        try {
            phrases.value = (
                await requestJson<{ data: ClinicPhrase[] }>(
                    `/visits/${encodeURIComponent(props.visitNumber)}/encounter/treatment-plan/phrases?expected_branch_id=${props.branchId}`,
                )
            ).data;
        } catch {
            phrases.value = null;
        }
    },
);
const pickDosage = (item: MedicineFormRow, value: string) => {
    item.dosage_composer = parseAmountUnit(value, dosageUnits);
    syncMedicine(item);
};
const pickDuration = (item: MedicineFormRow, value: string) => {
    item.duration_composer = parseAmountUnit(value, durationUnits, true);
    syncMedicine(item);
};
// "Others": the doctor's own wording. Open when the doctor asks for it, or when the order already holds a value that is
// neither a quick choice nor a clinic phrase, so nothing on the order is ever out of sight.
type TypedField = 'dosage' | 'frequency' | 'duration' | 'instruction' | 'route';
const typedKey = (item: MedicineFormRow, field: TypedField) =>
    `${orderKey(item)}:${field}`;
const fieldText = (
    item: Pick<
        MedicineFormRow,
        | 'dosage'
        | 'frequency'
        | 'duration'
        | 'administration_instruction'
        | 'route'
    >,
    field: TypedField,
) =>
    item[field === 'instruction' ? 'administration_instruction' : field].trim();
const ownWords = (item: MedicineFormRow, field: TypedField): boolean => {
    const value = fieldText(item, field);
    const quick = {
        dosage: () => DOSE_CHIPS.some((chip) => isDose(item, chip.value)),
        frequency: () => FREQUENCY_CHIPS.some((chip) => chip.value === value),
        duration: () => DAY_CHIPS.some((chip) => isDays(item, chip.value)),
        instruction: () =>
            INSTRUCTION_OPTIONS.some((chip) => chip.value === value),
        route: () => routePresets.includes(value),
    }[field];

    return (
        value !== '' &&
        !quick() &&
        !(phrases.value ?? []).some(
            (phrase) =>
                phrase.kind === field && [phrase.ms, phrase.en].includes(value),
        )
    );
};
const typing = (item: MedicineFormRow, field: TypedField): boolean =>
    typed.value[typedKey(item, field)] || ownWords(item, field);
// Owner, 31 Dec 2026: what the doctor typed in "Others" is kept for every doctor once the order is saved, like a Visit
// reason. Only words changed in this pop-up, and short enough for the drug label (60 characters, the list's own limit).
const newWords = (item: MedicineFormRow) => {
    const before = JSON.parse(
        editSnapshots[orderKey(item)] ?? 'null',
    ) as MedicineFormRow | null;

    return (
        ['dosage', 'frequency', 'duration', 'instruction', 'route'] as const
    )
        .filter(
            (field) =>
                ownWords(item, field) &&
                (!before ||
                    fieldText(before, field) !== fieldText(item, field)),
        )
        .map((kind) => ({ kind, text: fieldText(item, kind) }))
        .filter(({ text }) => text.length <= 60);
};
// The list is a help: if it cannot be updated, the saved order is untouched and the doctor carries on.
const changePhrases = async (
    method: 'POST' | 'PATCH',
    path: string,
    body: { phrases?: { kind: TypedField; text: string }[] } = {},
): Promise<boolean> => {
    if (body.phrases?.length === 0) {
        return true;
    }

    try {
        phrases.value = (
            await requestJson<{ data: ClinicPhrase[] }>(
                `/visits/${encodeURIComponent(props.visitNumber)}/encounter/treatment-plan/phrases${path}`,
                {
                    method,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                    },
                    body: JSON.stringify({
                        expected_branch_id: props.branchId,
                        ...body,
                    }),
                },
            )
        ).data;

        return true;
    } catch {
        return false;
    }
};
const deleting = ref<ClinicPhrase | null>(null);
const deleteBusy = ref(false);
const deleteError = ref('');
const askDelete = (phrase: ClinicPhrase) => {
    deleteError.value = '';
    deleting.value = phrase;
};
const confirmDelete = async () => {
    if (!deleting.value) {
        return;
    }

    deleteBusy.value = true;
    const done = await changePhrases('PATCH', `/${deleting.value.id}/archive`);
    deleteBusy.value = false;

    if (done) {
        deleting.value = null;
    } else {
        deleteError.value = 'The phrase could not be deleted. Try again.';
    }
};
const openTyped = (item: MedicineFormRow, field: TypedField) => {
    typed.value[typedKey(item, field)] = true;

    if (field === 'frequency' || field === 'route') {
        item[`${field}_custom`] = item[field];
        item[`${field}_choice`] = customChoice;
    }
};
const pickQuick = (
    item: MedicineFormRow,
    field: TypedField,
    pick: () => void,
) => {
    pick();
    typed.value[typedKey(item, field)] = false;
};
// A precaution is added to what is there, so a warning already on the order is never lost.
const addPrecaution = (item: MedicineFormRow, value: string) => {
    const current = item.precaution.trim();

    if (!current.includes(value)) {
        item.precaution = current ? `${current}, ${value}` : value;
    }
};
// Dose × times a day × days, only when the dose is in the medicine's own unit; the doctor still chooses to use it.
const suggestedQuantity = (item: MedicineFormRow): number | null => {
    const perDay = FREQUENCY_CHIPS.find(
        (chip) => chip.value === item.frequency,
    )?.perDay;
    const dose = Number(item.dosage_composer.amount);
    const amount = Number(item.duration_composer.amount);
    const days =
        item.duration_composer.unit === 'week'
            ? amount * 7
            : item.duration_composer.unit === 'day'
              ? amount
              : NaN;

    if (
        !perDay ||
        item.dosage_composer.mode !== 'structured' ||
        item.dosage_composer.unit.toLowerCase() !== item.unit.toLowerCase() ||
        !(dose > 0) ||
        !(days > 0)
    ) {
        return null;
    }

    return Math.round(dose * perDay * days * 1000) / 1000;
};
// A line the server or the checks refuse opens its pop-up, so the red boxes are in view.
watch(
    () => Object.keys(form.errors),
    (keys) => {
        const index = form.medicines.findIndex((_, i) =>
            keys.some((key) => key.startsWith(`medicines.${i}.`)),
        );

        if (index >= 0) {
            expandedOrders.value[orderKey(form.medicines[index])] = true;
        }
    },
);
// The typed fields beside "Others" are 40px boxes like the choices, not the tall global pill.
const typeBox =
    'h-10 w-full min-w-0 rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] !bg-white px-3 text-[14px] shadow-none outline-none focus-visible:!border-[#006ae0] focus-visible:ring-3 focus-visible:ring-[#006ae0]/20 aria-invalid:!border-destructive dark:!border-white/20 dark:!bg-card';
const syncMedicine = (item: MedicineFormRow) => {
    item.dosage = composeAmountUnit(item.dosage_composer);
    item.frequency =
        item.frequency_choice === customChoice
            ? item.frequency_custom.trim()
            : item.frequency_choice;
    item.duration = composeAmountUnit(item.duration_composer, true);
    item.route =
        item.route_choice === customChoice
            ? item.route_custom.trim()
            : item.route_choice;
};
const selectDosageUnit = (item: MedicineFormRow) => {
    if (item.dosage_composer.unit === customChoice) {
        item.dosage_composer.mode = 'custom';
        item.dosage_composer.unit = '';
        item.dosage_composer.custom = item.dosage;
    }

    syncMedicine(item);
};
const selectDurationUnit = (item: MedicineFormRow) => {
    if (item.duration_composer.unit === customChoice) {
        item.duration_composer.mode = 'custom';
        item.duration_composer.unit = '';
        item.duration_composer.custom = item.duration;
    }

    syncMedicine(item);
};
const useStructuredDosage = (item: MedicineFormRow) => {
    item.dosage_composer = {
        mode: 'structured',
        amount: '',
        unit: canonicalUnit(item.unit, dosageUnits) ?? '',
        custom: '',
    };
    syncMedicine(item);
};
const useStructuredDuration = (item: MedicineFormRow) => {
    item.duration_composer = {
        mode: 'structured',
        amount: '',
        unit: '',
        custom: '',
    };
    syncMedicine(item);
};
const moveRow = <T,>(rows: T[], index: number, direction: -1 | 1) => {
    const target = index + direction;

    if (target < 0 || target >= rows.length) {
        return;
    }

    const [row] = rows.splice(index, 1);
    rows.splice(target, 0, row);
};
const addService = (
    item: ServiceSearch,
    pack: PackageMark = null,
    quantity = '1',
) => {
    if (
        form.services.some((row) => row.catalogue_public_id === item.publicId)
    ) {
        return;
    }

    form.services.push({
        public_id: null,
        catalogue_public_id: item.publicId,
        package_public_id: pack?.publicId ?? null,
        package_name: pack?.name ?? null,
        quantity_ordered: quantity,
        clinical_instruction: '',
        display_name: item.displayName,
        code: item.code,
        unit: item.unit,
    });
    serviceResults.value = [];
    serviceQuery.value = '';
    addingService.value = false;
};
// OH-06c: also called (with callbacks) from Show.vue's "Save and hold" guard
// via the exposed `saveForHold`, so a dirty treatment plan draft is never
// silently stranded once On Hold makes canSave false.
const save = (onSuccess?: () => void, onError?: (message: string) => void) => {
    form.clearErrors();

    if (planProblem()) {
        const message = 'Fix the boxes marked in red first.';
        form.setError('medicines', message);
        onError?.(message);

        return;
    }

    for (const row of form.medicines) {
        for (const composer of [row.dosage_composer, row.duration_composer]) {
            if (
                composer.mode === 'structured' &&
                normalizeAmount(composer.amount) === null
            ) {
                const message =
                    'Enter a finite dosage or duration amount, or use Custom text.';
                form.setError('medicines', message);
                onError?.(message);

                return;
            }
        }
    }

    form.medicines.forEach(syncMedicine);

    form.transform((data) => ({
        ...data,
        medicines: data.medicines.map((row) => ({
            public_id: row.public_id,
            catalogue_public_id: row.catalogue_public_id,
            package_public_id: row.public_id ? null : row.package_public_id,
            quantity_ordered: row.quantity_ordered,
            dosage: row.dosage,
            frequency: row.frequency,
            duration: row.duration,
            route: row.route,
            administration_instruction: row.administration_instruction,
            indication: row.indication,
            precaution: row.precaution,
        })),
        services: data.services.map((row) => ({
            public_id: row.public_id,
            catalogue_public_id: row.catalogue_public_id,
            package_public_id: row.public_id ? null : row.package_public_id,
            quantity_ordered: row.quantity_ordered,
            clinical_instruction: row.clinical_instruction,
        })),
    })).put(
        `/visits/${encodeURIComponent(props.visitNumber)}/encounter/treatment-plan`,
        {
            preserveScroll: true,
            onSuccess: () => {
                // The content just saved now matches the server; adopt the
                // fresh props (including the bumped lock_version) as one
                // atomic operation and re-baseline the form as clean.
                adoptLatestRecord();
                onSuccess?.();
            },
            onError: () => {
                onError?.(
                    Object.values(form.errors as Record<string, string>)[0] ??
                        'The Treatment Plan could not be saved. Review the latest information and try again.',
                );
            },
        },
    );
};

// OH-06c: Clinical/Show.vue's On Hold guard needs to know whether this
// sibling panel's own draft has unsaved edits, and - if the doctor chooses
// "Hold without saving" - needs a way to discard them. Exposed as plain
// functions (not refs) so the parent's own computed properties can call them
// directly without unwrapping.
// PKG-4a (owner, 14 Dec 2026): Add package puts the package's contents into this draft, prefilled with the package's
// directions; the doctor reviews them and saves the plan as usual. Returns why it could not, or null when added.
const addPackage = (pack: {
    publicId: string;
    name: string;
    medicines: MedicineSearch[];
    services: Array<ServiceSearch & { quantity: string }>;
}): string | null => {
    if (!props.plan.canSave) {
        return 'The treatment plan cannot be changed now.';
    }

    if (pack.medicines.length && !medicineSearchOpen.value) {
        return 'Review allergies first: this package has medicines.';
    }

    const inPlan = [...form.medicines, ...form.services];
    const clash = [...pack.medicines, ...pack.services].find((item) =>
        inPlan.some(
            (row) =>
                row.catalogue_public_id === item.publicId ||
                (row.public_id !== null && row.code === item.code),
        ),
    );

    if (clash) {
        return `${clash.displayName} is already in the plan. Withdraw it first, or order the package's items one by one.`;
    }

    const mark = { publicId: pack.publicId, name: pack.name };
    pack.medicines.forEach((item) => addMedicine(item, mark));
    pack.services.forEach((item) => addService(item, mark, item.quantity));
    addedPackageItems.value.push(
        ...pack.medicines.map((item) => ({
            packageName: pack.name,
            id: item.publicId,
            name: item.displayName,
            quantity: item.usualQuantity ?? '',
        })),
        ...pack.services.map((item) => ({
            packageName: pack.name,
            id: item.publicId,
            name: item.displayName,
            quantity: item.quantity,
        })),
    );

    return null;
};

defineExpose({
    isDirty: () => form.isDirty,
    addPackage,
    // Iris slice 2: a suggested catalogue medicine goes through the same add, and only once allergies are reviewed.
    addSuggestedMedicine: (item: MedicineSearch): boolean => {
        if (!medicineSearchOpen.value) {
            return false;
        }

        addMedicine(item);

        return true;
    },
    discardDraft: () => {
        form.reset();
        form.clearErrors();
    },
    saveForHold: (
        onSuccess: () => void,
        onError: (message: string) => void,
    ) => {
        if (!form.isDirty) {
            onSuccess();

            return;
        }

        save(onSuccess, onError);
    },
    // Q-14: the same save under a name that does not say Hold (saveForHold stays as it is: two tests pin its call).
    saveDraft: (onSuccess: () => void, onError: (message: string) => void) => {
        if (!form.isDirty) {
            onSuccess();

            return;
        }

        save(onSuccess, onError);
    },
    openComplete: () => {
        sendOpen.value = true;
    },
});
</script>

<template>
    <!-- Page review 20: the plan sits in the Consultation work card's tab, so it draws no card of its own. -->
    <section
        class="flex min-w-0 flex-col"
        data-testid="consultation-treatment-plan"
    >
        <!-- UI-P0-2 (audit S-03): read only once the consultation is completed; Reopen stays below. -->
        <fieldset
            :disabled="plan.checkout !== null"
            class="max-h-[calc(100dvh-15rem)] min-h-0 min-w-0 flex-1 space-y-4 overflow-y-auto p-1"
        >
            <!-- Prototype (owner, 21 Dec 2026): the title and one "+ Add" pill for a medicine or a service. -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2
                    class="text-[15px] font-bold"
                    title="Clinical orders only. Dispensary fulfilment follows Complete Consultation. Billing is outside this workspace."
                >
                    Treatment plan
                </h2>
                <span
                    v-if="plan.status === 'ready_for_dispensing'"
                    class="rounded-full bg-success-wash px-2.5 py-1 text-xs font-medium text-success"
                    >{{
                        plan.status === 'ready_for_dispensing'
                            ? 'Sent to Dispensary'
                            : 'In progress'
                    }}</span
                >
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="inline-flex h-8 w-[240px] items-center justify-between gap-1 rounded-[10px] border border-[#007aff] bg-card px-3 text-[14px] font-semibold text-foreground hover:bg-[#007aff]/5 disabled:opacity-50"
                            :aria-expanded="addingMedicine || addingService"
                            data-testid="treatment-plan-add"
                        >
                            <span class="inline-flex items-center gap-1"
                                ><Plus class="size-3.5" aria-hidden="true" />
                                Add</span
                            >
                            <ChevronDown class="size-4" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        @close-auto-focus="focusSearch"
                    >
                        <DropdownMenuItem
                            data-testid="add-medicine"
                            @select="addingMedicine || openSearch('medicines')"
                            >Medicine</DropdownMenuItem
                        >
                        <DropdownMenuItem
                            data-testid="add-service"
                            @select="addingService || openSearch('services')"
                            >Service or procedure</DropdownMenuItem
                        >
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <div
                v-if="recordDrifted"
                role="alert"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-warning-wash p-3 text-sm text-warning-strong"
            >
                <span class="flex items-start gap-2">
                    <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                    This Treatment Plan has changed elsewhere. Reload to see the
                    latest version - your draft has not been saved.
                </span>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="adoptLatestRecord"
                >
                    Reload
                </Button>
            </div>

            <div
                v-if="!allergyReady"
                role="status"
                class="rounded-2xl bg-warning-wash px-4 py-3 text-sm text-warning-strong"
            >
                New or changed medicine instructions require a current Allergy
                Profile review for this consultation. Reordering or withdrawing
                an existing medicine remains available.
                <a href="#consultation-allergies" class="font-medium underline"
                    >Review allergies</a
                >
            </div>

            <div class="space-y-2.5">
                <h3 class="sr-only">Medicines</h3>
                <div
                    v-if="addingMedicine"
                    id="medicine-search"
                    class="space-y-2.5 border-b border-border/70 pb-3"
                >
                    <label class="relative block text-sm">
                        <span class="sr-only">Find medicine</span>
                        <input
                            ref="medicineInput"
                            v-model="medicineQuery"
                            class="!h-10 w-full rounded-[10px] !border-[1px] border border-0 border-solid !border-[#c7c7cc] border-input bg-card pr-24 pl-3 text-[14px] outline-none focus-visible:!border-[#007aff] focus-visible:ring-3 focus-visible:ring-ring/40 disabled:cursor-not-allowed disabled:opacity-70 dark:!border-white/20"
                            autocomplete="off"
                            placeholder="Type a medicine name or code"
                            :disabled="!medicineSearchOpen"
                            @keyup.enter.prevent="search('medicines')"
                        />
                        <span
                            class="absolute top-0 right-3 flex h-10 items-center text-xs text-muted-foreground"
                            role="status"
                        >
                            <LoaderCircle
                                v-if="searchingMedicine"
                                class="size-4 animate-spin"
                                aria-label="Searching"
                            />
                            <template v-else-if="medicineSearched">{{
                                medicineResults.length === 20
                                    ? 'First 20 shown'
                                    : `${medicineResults.length} found`
                            }}</template>
                        </span>
                    </label>
                    <p
                        v-if="
                            medicineSearched &&
                            !searchingMedicine &&
                            !medicineResults.length
                        "
                        class="text-sm text-muted-foreground"
                    >
                        No matches. Try another name or code.
                    </p>
                    <div
                        v-if="medicineForms.length > 1"
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-label="Show one form"
                    >
                        <button
                            v-for="pill in [
                                { name: '', count: medicineResults.length },
                                ...medicineForms,
                            ]"
                            :key="pill.name"
                            type="button"
                            class="h-7 rounded-full border px-3 text-xs font-semibold"
                            :class="
                                medicineForm === pill.name
                                    ? 'border-[#006ae0] bg-[#006ae0] text-white'
                                    : 'border-black/15 bg-card text-foreground hover:bg-muted dark:border-white/15'
                            "
                            :aria-pressed="medicineForm === pill.name"
                            @click="medicineForm = pill.name"
                        >
                            {{ pill.name || 'All' }} {{ pill.count }}
                        </button>
                    </div>
                    <table
                        v-if="medicineResults.length"
                        class="w-full text-left text-[13px]"
                        data-testid="medicine-results"
                    >
                        <thead>
                            <tr
                                class="border-b border-border text-xs text-muted-foreground"
                            >
                                <th class="py-1.5 pr-2 pl-1 font-semibold">
                                    Medicine
                                </th>
                                <th class="px-2 py-1.5 font-semibold">
                                    In stock
                                </th>
                                <th class="px-2 py-1.5 font-semibold">
                                    Expires first
                                </th>
                                <th class="py-1.5 pl-2">
                                    <span class="sr-only">Add</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in medicineRows"
                                :key="item.publicId"
                                class="border-b border-border/60 last:border-b-0"
                            >
                                <td class="py-2 pr-2 pl-1">
                                    <span
                                        class="block font-semibold break-words"
                                        :class="
                                            item.inStock === 0
                                                ? 'text-muted-foreground'
                                                : ''
                                        "
                                        >{{ item.displayName }}</span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ item.code
                                        }}<template v-if="extraStrength(item)">
                                            ·
                                            {{ extraStrength(item) }}</template
                                        ></span
                                    >
                                </td>
                                <td class="px-2 py-2 whitespace-nowrap">
                                    <span
                                        v-if="item.inStock"
                                        class="rounded-full bg-[#e9f8ee] px-2 py-0.5 text-xs font-semibold text-[#1d7a3a] tabular-nums dark:bg-success/15 dark:text-success"
                                        >{{ quantityLabel(item.inStock) }}
                                        {{ item.unit }}</span
                                    >
                                    <span
                                        v-else-if="item.inStock === 0"
                                        class="rounded-full bg-[#fdecec] px-2 py-0.5 text-xs font-semibold text-[#c7141f] dark:bg-destructive/15 dark:text-destructive"
                                        >Out of stock</span
                                    >
                                    <span
                                        v-else
                                        class="text-muted-foreground"
                                        title="This medicine is not linked to a stock item yet."
                                        >—</span
                                    >
                                </td>
                                <td
                                    class="px-2 py-2 whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        v-if="item.firstExpiry"
                                        :class="
                                            expiresSoon(item.firstExpiry)
                                                ? 'rounded-full bg-[#fff4dc] px-2 py-0.5 text-xs font-semibold text-[#8a5a00] dark:bg-warning/15 dark:text-warning-strong'
                                                : ''
                                        "
                                        >{{
                                            formatDate(item.firstExpiry)
                                        }}</span
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td class="py-2 pl-2 text-right">
                                    <button
                                        type="button"
                                        class="h-7 rounded-full border border-[#007aff] bg-card px-3 text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-[#007aff]/5 disabled:border-border disabled:text-muted-foreground dark:text-primary"
                                        :disabled="inPlan(item)"
                                        :aria-label="`Add ${item.displayName}`"
                                        @click="addMedicine(item)"
                                    >
                                        {{ inPlan(item) ? 'Added' : '+ Add' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-for="(item, index) in form.medicines"
                    :key="item.public_id ?? item.catalogue_public_id ?? index"
                    class="space-y-1 border-t border-border/70 py-2"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-1"
                    >
                        <div
                            class="flex min-w-[12rem] flex-1 items-center gap-3 text-sm font-semibold"
                        >
                            <span class="min-w-0">
                                <span class="text-[15px] break-words">{{
                                    item.display_name
                                }}</span>
                                <span
                                    v-if="item.package_name"
                                    class="ml-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary"
                                    data-testid="order-package-badge"
                                    >{{ item.package_name }}</span
                                >
                                <span
                                    class="ml-1 font-normal text-muted-foreground"
                                    >· {{ item.code
                                    }}<template v-if="item.strength">
                                        · {{ item.strength }}</template
                                    ></span
                                >
                                <!-- PNL-MED-3: a chip with this row's Panel medicine warnings. -->
                                <PanelMedicineWarnings
                                    :warnings="panelCheck.forKey(rowKey(item))"
                                    place="row"
                                />
                            </span>
                        </div>
                        <div class="flex shrink-0 items-center gap-0.5">
                            <!-- Demo Consultation: the quantity on the right of the row card. -->
                            <span
                                class="mr-2 text-sm font-semibold whitespace-nowrap tabular-nums"
                                data-testid="medicine-row-quantity"
                                >{{ quantityLabel(item.quantity_ordered) }}
                                {{ item.unit }}</span
                            >
                        </div>
                    </div>
                    <p
                        class="text-xs break-words text-muted-foreground sm:truncate"
                        :title="directions(item)"
                    >
                        {{ directions(item) || 'Instructions not entered' }}
                    </p>
                    <div class="flex items-center gap-0.5">
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="h-7 px-1.5 text-[12px] font-semibold text-primary hover:bg-primary/5 hover:text-primary"
                            :aria-expanded="!!expandedOrders[orderKey(item)]"
                            @click="toggleOrder(item)"
                            >Edit</Button
                        >
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            class="size-7"
                            :disabled="index === 0"
                            :aria-label="`Move ${item.display_name} up`"
                            @click="moveRow(form.medicines, index, -1)"
                            ><ArrowUp class="size-3.5"
                        /></Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            class="size-7"
                            :disabled="index === form.medicines.length - 1"
                            :aria-label="`Move ${item.display_name} down`"
                            @click="moveRow(form.medicines, index, 1)"
                            ><ArrowDown class="size-3.5"
                        /></Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="h-7 px-1.5 text-[12px] font-semibold text-destructive hover:bg-destructive/5 hover:text-destructive"
                            :aria-label="`Withdraw ${item.display_name}`"
                            @click="form.medicines.splice(index, 1)"
                            >Withdraw</Button
                        >
                    </div>
                    <p
                        v-if="prefilledOrders[orderKey(item)]"
                        :id="`prefill-note-${orderKey(item)}`"
                        role="status"
                        class="text-xs text-muted-foreground"
                        data-testid="prefill-note"
                    >
                        Prefilled from the catalogue. Check the quantity, dosage
                        and directions before saving.
                        <span
                            v-if="
                                prefilledOrders[orderKey(item)]
                                    .indicationTooLong
                            "
                            class="font-medium text-warning-strong"
                            data-testid="prefill-indication-warning"
                            >The indication is longer than
                            {{ INDICATION_LABEL_LIMIT }} characters, so the drug
                            label will be blocked until it is shortened.</span
                        >
                    </p>
                    <Dialog
                        :open="!!expandedOrders[orderKey(item)]"
                        @update:open="
                            (open) => {
                                if (!open) cancelMedicineEdit(item);
                            }
                        "
                    >
                        <DialogContent
                            class="confirm-card form-card sm:max-w-[640px]"
                            data-testid="medicine-edit-dialog"
                        >
                            <DialogTitle
                                >Edit {{ item.display_name }}</DialogTitle
                            >
                            <ConfirmHero
                                label="Medicine order"
                                :value="item.display_name"
                                :detail="
                                    [item.code, item.strength]
                                        .filter(Boolean)
                                        .join(' · ')
                                "
                            />
                            <div class="form-panel">
                                <DialogDescription class="sr-only"
                                    >{{ item.code
                                    }}{{
                                        item.strength
                                            ? ` · ${item.strength}`
                                            : ''
                                    }}</DialogDescription
                                >
                                <div
                                    v-show="
                                        expandedOrders[orderKey(item)] ||
                                        Object.keys(form.errors).some((key) =>
                                            key.startsWith(
                                                `medicines.${index}.`,
                                            ),
                                        )
                                    "
                                    class="space-y-2"
                                >
                                    <div class="space-y-3">
                                        <OrderChoiceRow
                                            label="Dosage"
                                            :options="DOSE_CHIPS"
                                            :chosen="
                                                (value) => isDose(item, value)
                                            "
                                            :typing="typing(item, 'dosage')"
                                            @pick="
                                                (value) =>
                                                    pickQuick(
                                                        item,
                                                        'dosage',
                                                        () =>
                                                            pickDose(
                                                                item,
                                                                value,
                                                            ),
                                                    )
                                            "
                                            @others="openTyped(item, 'dosage')"
                                            ><div
                                                class="contents"
                                                @focusin="
                                                    openTyped(item, 'dosage')
                                                "
                                            >
                                                <div
                                                    v-if="
                                                        item.dosage_composer
                                                            .mode ===
                                                        'structured'
                                                    "
                                                    class="grid w-full max-w-[15rem] grid-cols-[minmax(70px,1fr)_minmax(105px,1.3fr)] gap-1"
                                                >
                                                    <input
                                                        v-model="
                                                            item.dosage_composer
                                                                .amount
                                                        "
                                                        type="number"
                                                        step="any"
                                                        inputmode="decimal"
                                                        aria-label="Dosage amount"
                                                        class="border-input bg-card focus-visible:ring-3"
                                                        :class="typeBox"
                                                        @input="
                                                            syncMedicine(item)
                                                        "
                                                    />
                                                    <OperationalSelect
                                                        trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white text-[14px] dark:!border-white/20 dark:!bg-card"
                                                        v-model="
                                                            item.dosage_composer
                                                                .unit
                                                        "
                                                        label="Dosage unit"
                                                        :options="
                                                            dosageUnitOptions
                                                        "
                                                        @update:model-value="
                                                            selectDosageUnit(
                                                                item,
                                                            )
                                                        "
                                                    />
                                                </div>
                                                <div
                                                    v-else
                                                    class="flex w-full max-w-[17rem] gap-1"
                                                >
                                                    <input
                                                        v-model="
                                                            item.dosage_composer
                                                                .custom
                                                        "
                                                        maxlength="255"
                                                        aria-label="Custom dosage"
                                                        class="flex-1 border-input bg-card focus-visible:ring-3"
                                                        :class="typeBox"
                                                        @input="
                                                            syncMedicine(item)
                                                        "
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        class="h-10 px-2"
                                                        @click="
                                                            useStructuredDosage(
                                                                item,
                                                            )
                                                        "
                                                        >Units</Button
                                                    >
                                                </div>
                                            </div>
                                            <span
                                                v-if="
                                                    composerAmountProblem(
                                                        item.dosage_composer,
                                                    )
                                                "
                                                class="block w-full text-xs text-destructive"
                                                data-testid="plan-amount-problem"
                                                >{{
                                                    composerAmountProblem(
                                                        item.dosage_composer,
                                                    )
                                                }}</span
                                            >
                                            <template #phrases
                                                ><span
                                                    v-if="
                                                        !typing(item, 'dosage')
                                                    "
                                                    class="text-[13px] text-muted-foreground"
                                                    >{{
                                                        item.dosage_composer
                                                            .unit || item.unit
                                                    }}</span
                                                ><ClinicPhraseMenu
                                                    @delete="askDelete"
                                                    v-model:language="
                                                        phraseLanguage
                                                    "
                                                    label="Dosage"
                                                    :phrases="
                                                        phrasesFor('dosage')
                                                    "
                                                    :value="
                                                        typing(
                                                            item,
                                                            'dosage',
                                                        ) ||
                                                        DOSE_CHIPS.some(
                                                            (chip) =>
                                                                isDose(
                                                                    item,
                                                                    chip.value,
                                                                ),
                                                        )
                                                            ? ''
                                                            : item.dosage
                                                    "
                                                    @pick="
                                                        (text) =>
                                                            pickQuick(
                                                                item,
                                                                'dosage',
                                                                () =>
                                                                    pickDosage(
                                                                        item,
                                                                        text,
                                                                    ),
                                                            )
                                                    " /></template
                                        ></OrderChoiceRow>
                                        <OrderChoiceRow
                                            label="Frequency"
                                            :options="FREQUENCY_OPTIONS"
                                            :chosen="
                                                (value) =>
                                                    item.frequency === value
                                            "
                                            :typing="typing(item, 'frequency')"
                                            @pick="
                                                (value) =>
                                                    pickQuick(
                                                        item,
                                                        'frequency',
                                                        () =>
                                                            pickFrequency(
                                                                item,
                                                                value,
                                                            ),
                                                    )
                                            "
                                            @others="
                                                openTyped(item, 'frequency')
                                            "
                                            ><input
                                                v-model="item.frequency_custom"
                                                maxlength="255"
                                                aria-label="Frequency"
                                                class="max-w-[17rem] border-input bg-card focus-visible:ring-3"
                                                :class="typeBox"
                                                @focus="
                                                    openTyped(item, 'frequency')
                                                "
                                                @input="
                                                    syncMedicine(item)
                                                " /><template #phrases
                                                ><ClinicPhraseMenu
                                                    @delete="askDelete"
                                                    v-model:language="
                                                        phraseLanguage
                                                    "
                                                    label="Frequency"
                                                    :phrases="
                                                        phrasesFor('frequency')
                                                    "
                                                    :value="
                                                        typing(
                                                            item,
                                                            'frequency',
                                                        ) ||
                                                        FREQUENCY_OPTIONS.some(
                                                            (chip) =>
                                                                chip.value ===
                                                                item.frequency,
                                                        )
                                                            ? ''
                                                            : item.frequency
                                                    "
                                                    @pick="
                                                        (text) =>
                                                            pickQuick(
                                                                item,
                                                                'frequency',
                                                                () =>
                                                                    pickFrequency(
                                                                        item,
                                                                        text,
                                                                    ),
                                                            )
                                                    " /></template
                                        ></OrderChoiceRow>
                                        <OrderChoiceRow
                                            label="Duration"
                                            optional
                                            :options="DAY_CHIPS"
                                            :chosen="
                                                (value) => isDays(item, value)
                                            "
                                            :typing="typing(item, 'duration')"
                                            @pick="
                                                (value) =>
                                                    pickQuick(
                                                        item,
                                                        'duration',
                                                        () =>
                                                            pickDays(
                                                                item,
                                                                value,
                                                            ),
                                                    )
                                            "
                                            @others="
                                                openTyped(item, 'duration')
                                            "
                                            ><div
                                                class="contents"
                                                @focusin="
                                                    openTyped(item, 'duration')
                                                "
                                            >
                                                <div
                                                    v-if="
                                                        item.duration_composer
                                                            .mode ===
                                                        'structured'
                                                    "
                                                    class="grid w-full max-w-[15rem] grid-cols-[minmax(70px,1fr)_minmax(105px,1.3fr)] gap-1"
                                                >
                                                    <input
                                                        v-model="
                                                            item
                                                                .duration_composer
                                                                .amount
                                                        "
                                                        type="number"
                                                        step="any"
                                                        inputmode="decimal"
                                                        aria-label="Duration amount"
                                                        class="border-input bg-card focus-visible:ring-3"
                                                        :class="typeBox"
                                                        @input="
                                                            syncMedicine(item)
                                                        "
                                                    />
                                                    <OperationalSelect
                                                        trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white text-[14px] dark:!border-white/20 dark:!bg-card"
                                                        v-model="
                                                            item
                                                                .duration_composer
                                                                .unit
                                                        "
                                                        label="Duration unit"
                                                        :options="
                                                            durationUnitOptions
                                                        "
                                                        @update:model-value="
                                                            selectDurationUnit(
                                                                item,
                                                            )
                                                        "
                                                    />
                                                </div>
                                                <div
                                                    v-else
                                                    class="flex w-full max-w-[17rem] gap-1"
                                                >
                                                    <input
                                                        v-model="
                                                            item
                                                                .duration_composer
                                                                .custom
                                                        "
                                                        maxlength="255"
                                                        aria-label="Custom duration"
                                                        class="flex-1 border-input bg-card focus-visible:ring-3"
                                                        :class="typeBox"
                                                        @input="
                                                            syncMedicine(item)
                                                        "
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        class="h-10 px-2"
                                                        @click="
                                                            useStructuredDuration(
                                                                item,
                                                            )
                                                        "
                                                        >Units</Button
                                                    >
                                                </div>
                                            </div>
                                            <span
                                                v-if="
                                                    composerAmountProblem(
                                                        item.duration_composer,
                                                    )
                                                "
                                                class="block w-full text-xs text-destructive"
                                                data-testid="plan-amount-problem"
                                                >{{
                                                    composerAmountProblem(
                                                        item.duration_composer,
                                                    )
                                                }}</span
                                            >
                                            <template #phrases
                                                ><ClinicPhraseMenu
                                                    @delete="askDelete"
                                                    v-model:language="
                                                        phraseLanguage
                                                    "
                                                    label="Duration"
                                                    :phrases="
                                                        phrasesFor('duration')
                                                    "
                                                    :value="
                                                        typing(item, 'duration')
                                                            ? ''
                                                            : item.duration
                                                    "
                                                    @pick="
                                                        (text) =>
                                                            pickQuick(
                                                                item,
                                                                'duration',
                                                                () =>
                                                                    pickDuration(
                                                                        item,
                                                                        text,
                                                                    ),
                                                            )
                                                    " /></template
                                        ></OrderChoiceRow>
                                        <OrderChoiceRow
                                            label="Instruction"
                                            optional
                                            :options="INSTRUCTION_OPTIONS"
                                            :chosen="
                                                (value) =>
                                                    item.administration_instruction ===
                                                    value
                                            "
                                            :typing="
                                                typing(item, 'instruction')
                                            "
                                            @pick="
                                                (value) =>
                                                    pickQuick(
                                                        item,
                                                        'instruction',
                                                        () =>
                                                            pickInstruction(
                                                                item,
                                                                value,
                                                            ),
                                                    )
                                            "
                                            @others="
                                                openTyped(item, 'instruction')
                                            "
                                            ><input
                                                v-model="
                                                    item.administration_instruction
                                                "
                                                maxlength="2000"
                                                aria-label="Instruction"
                                                class="max-w-[17rem] border-input bg-card focus-visible:ring-3"
                                                :class="typeBox"
                                                @focus="
                                                    openTyped(
                                                        item,
                                                        'instruction',
                                                    )
                                                " /><template #phrases
                                                ><ClinicPhraseMenu
                                                    @delete="askDelete"
                                                    v-model:language="
                                                        phraseLanguage
                                                    "
                                                    label="Instruction"
                                                    :phrases="
                                                        phrasesFor(
                                                            'instruction',
                                                        )
                                                    "
                                                    :value="
                                                        typing(
                                                            item,
                                                            'instruction',
                                                        ) ||
                                                        INSTRUCTION_OPTIONS.some(
                                                            (chip) =>
                                                                chip.value ===
                                                                item.administration_instruction,
                                                        )
                                                            ? ''
                                                            : item.administration_instruction
                                                    "
                                                    @pick="
                                                        (text) =>
                                                            pickQuick(
                                                                item,
                                                                'instruction',
                                                                () =>
                                                                    (item.administration_instruction =
                                                                        text),
                                                            )
                                                    " /></template
                                        ></OrderChoiceRow>
                                        <OrderChoiceRow
                                            label="Route"
                                            optional
                                            :options="ROUTE_OPTIONS"
                                            :chosen="
                                                (value) => item.route === value
                                            "
                                            :typing="typing(item, 'route')"
                                            @pick="
                                                (value) =>
                                                    pickQuick(
                                                        item,
                                                        'route',
                                                        () =>
                                                            pickRoute(
                                                                item,
                                                                value,
                                                            ),
                                                    )
                                            "
                                            @others="openTyped(item, 'route')"
                                            ><input
                                                v-model="item.route_custom"
                                                maxlength="255"
                                                aria-label="Route"
                                                class="max-w-[17rem] border-input bg-card focus-visible:ring-3"
                                                :class="typeBox"
                                                @focus="
                                                    openTyped(item, 'route')
                                                "
                                                @input="
                                                    syncMedicine(item)
                                                " /><template #phrases
                                                ><ClinicPhraseMenu
                                                    @delete="askDelete"
                                                    v-model:language="
                                                        phraseLanguage
                                                    "
                                                    label="Route"
                                                    :phrases="
                                                        phrasesFor('route')
                                                    "
                                                    :value="
                                                        typing(item, 'route') ||
                                                        routePresets.includes(
                                                            item.route,
                                                        )
                                                            ? ''
                                                            : item.route
                                                    "
                                                    @pick="
                                                        (text) =>
                                                            pickQuick(
                                                                item,
                                                                'route',
                                                                () => {
                                                                    item.route_choice =
                                                                        text;
                                                                    syncMedicine(
                                                                        item,
                                                                    );
                                                                },
                                                            )
                                                    " /></template
                                        ></OrderChoiceRow>
                                        <div>
                                            <label
                                                class="block w-40 text-[13px] font-semibold"
                                                ><span
                                                    >Quantity ({{
                                                        item.unit
                                                    }})</span
                                                ><input
                                                    v-model="
                                                        item.quantity_ordered
                                                    "
                                                    type="number"
                                                    min="0.001"
                                                    step="0.001"
                                                    :aria-invalid="
                                                        orderedQuantityProblem(
                                                            item.quantity_ordered,
                                                        ) !== ''
                                                    "
                                                    class="mt-1 border-input bg-card font-normal focus-visible:ring-3"
                                                    :class="typeBox"
                                            /></label>
                                            <span
                                                v-if="
                                                    orderedQuantityProblem(
                                                        item.quantity_ordered,
                                                    )
                                                "
                                                class="mt-1 block text-xs text-destructive"
                                                data-testid="plan-quantity-problem"
                                                >{{
                                                    orderedQuantityProblem(
                                                        item.quantity_ordered,
                                                    )
                                                }}</span
                                            >
                                        </div>
                                        <div
                                            v-if="
                                                suggestedQuantity(item) !== null
                                            "
                                            class="flex items-center justify-between gap-2 rounded-[10px] bg-[#e9f8ee] px-3 py-2 text-[13px] font-semibold text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300"
                                            data-testid="plan-suggested-quantity"
                                        >
                                            <span
                                                >Quantity
                                                {{ suggestedQuantity(item) }}
                                                {{ item.unit }}</span
                                            >
                                            <button
                                                v-if="
                                                    Number(
                                                        item.quantity_ordered,
                                                    ) !==
                                                    suggestedQuantity(item)
                                                "
                                                type="button"
                                                class="cursor-pointer underline"
                                                @click="
                                                    item.quantity_ordered =
                                                        String(
                                                            suggestedQuantity(
                                                                item,
                                                            ),
                                                        )
                                                "
                                            >
                                                Use this
                                            </button>
                                            <span v-else>✓ Used</span>
                                        </div>
                                    </div>
                                    <details
                                        class="group text-xs text-muted-foreground"
                                    >
                                        <summary
                                            class="flex w-fit cursor-pointer list-none items-center gap-1 rounded px-1 py-0.5 font-medium text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >
                                            <ChevronDown
                                                class="size-3.5 transition-transform group-open:rotate-180"
                                            />
                                            More details
                                            <span
                                                v-if="
                                                    item.indication ||
                                                    item.precaution
                                                "
                                                class="text-muted-foreground"
                                                >· Added</span
                                            >
                                        </summary>
                                        <div
                                            class="mt-2 grid gap-2 md:grid-cols-2"
                                        >
                                            <label
                                                ><span>Indication</span
                                                ><textarea
                                                    v-model="item.indication"
                                                    :aria-describedby="
                                                        prefilledOrders[
                                                            orderKey(item)
                                                        ]?.indicationTooLong
                                                            ? `prefill-note-${orderKey(item)}`
                                                            : undefined
                                                    "
                                                    maxlength="2000"
                                                    rows="2"
                                                    class="mt-1 w-full rounded-md border border-input bg-card p-2 text-sm text-foreground outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                                />
                                            </label>
                                            <div>
                                                <label
                                                    ><span
                                                        >Precaution / additional
                                                        instruction</span
                                                    ><textarea
                                                        v-model="
                                                            item.precaution
                                                        "
                                                        maxlength="2000"
                                                        rows="2"
                                                        class="mt-1 w-full rounded-md border border-input bg-card p-2 text-sm text-foreground outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                                    />
                                                </label>
                                                <div class="mt-1.5">
                                                    <ClinicPhraseMenu
                                                        @delete="askDelete"
                                                        v-model:language="
                                                            phraseLanguage
                                                        "
                                                        label="Precaution"
                                                        :phrases="
                                                            phrasesFor(
                                                                'precaution',
                                                            )
                                                        "
                                                        value=""
                                                        @pick="
                                                            (text) =>
                                                                addPrecaution(
                                                                    item,
                                                                    text,
                                                                )
                                                        "
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </details>
                                </div>
                                <p
                                    v-if="form.errors.medicines"
                                    class="text-[12px] text-destructive"
                                >
                                    {{ form.errors.medicines }}
                                </p>
                            </div>
                            <div class="confirm-actions">
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="cancelMedicineEdit(item)"
                                    >Cancel</Button
                                >
                                <Button
                                    type="button"
                                    :disabled="form.processing"
                                    @click="saveMedicineEdit(item)"
                                    >{{
                                        form.processing ? 'Saving…' : 'Save'
                                    }}</Button
                                >
                            </div></DialogContent
                        >
                    </Dialog>
                </div>
            </div>

            <div class="space-y-2.5">
                <h3 class="sr-only">Services and procedures</h3>
                <div
                    v-if="addingService"
                    id="service-search"
                    class="flex flex-wrap items-end gap-2 rounded-2xl bg-primary/5 p-3"
                >
                    <label class="min-w-0 flex-1 text-sm"
                        ><span>Find service / procedure</span
                        ><input
                            ref="serviceInput"
                            v-model="serviceQuery"
                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                            autocomplete="off"
                            @keyup.enter.prevent="search('services')"
                    /></label>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        :disabled="searchingService"
                        @click="search('services')"
                        ><LoaderCircle
                            v-if="searchingService"
                            class="size-4 animate-spin"
                        /><Search v-else class="size-4" /> Search</Button
                    >
                </div>
                <div
                    v-if="serviceResults.length"
                    class="divide-y overflow-hidden rounded-2xl bg-card-quiet"
                >
                    <button
                        v-for="item in serviceResults"
                        :key="item.publicId"
                        type="button"
                        class="flex w-full items-center justify-between px-3 py-2 text-left text-sm hover:bg-muted"
                        @click="addService(item)"
                    >
                        <span
                            ><strong>{{ item.displayName }}</strong> ·
                            {{ item.code }}</span
                        ><Plus class="size-4" />
                    </button>
                </div>
                <div
                    v-for="(item, index) in form.services"
                    :key="item.public_id ?? item.catalogue_public_id ?? index"
                    class="space-y-1 border-t border-border/70 py-2"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-1"
                    >
                        <div
                            class="flex min-w-0 items-center gap-3 text-sm font-semibold"
                        >
                            <span class="min-w-0">
                                {{ item.display_name }}
                                <span
                                    v-if="item.package_name"
                                    class="ml-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary"
                                    data-testid="order-package-badge"
                                    >{{ item.package_name }}</span
                                >
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{ item.code }} ·
                                    {{ item.quantity_ordered }}
                                    {{ item.unit }}
                                </span>
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-0.5">
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="h-7 px-1.5 text-[12px] font-semibold text-primary hover:bg-primary/5 hover:text-primary"
                            :aria-expanded="!!expandedOrders[orderKey(item)]"
                            @click="toggleOrder(item)"
                            >Edit</Button
                        >
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            class="size-7"
                            :disabled="index === 0"
                            :aria-label="`Move ${item.display_name} up`"
                            @click="moveRow(form.services, index, -1)"
                            ><ArrowUp class="size-3.5"
                        /></Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            class="size-7"
                            :disabled="index === form.services.length - 1"
                            :aria-label="`Move ${item.display_name} down`"
                            @click="moveRow(form.services, index, 1)"
                            ><ArrowDown class="size-3.5"
                        /></Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="h-7 px-1.5 text-[12px] font-semibold text-destructive hover:bg-destructive/5 hover:text-destructive"
                            :aria-label="`Withdraw ${item.display_name}`"
                            @click="form.services.splice(index, 1)"
                            >Withdraw</Button
                        >
                    </div>
                    <div
                        v-show="
                            expandedOrders[orderKey(item)] ||
                            Object.keys(form.errors).some((key) =>
                                key.startsWith(`services.${index}.`),
                            )
                        "
                        class="grid gap-2 sm:grid-cols-2"
                    >
                        <label class="text-xs"
                            ><span>Quantity ({{ item.unit }})</span
                            ><input
                                v-model="item.quantity_ordered"
                                type="number"
                                min="0.001"
                                step="0.001"
                                :aria-invalid="
                                    orderedQuantityProblem(
                                        item.quantity_ordered,
                                    ) !== ''
                                "
                                class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 text-sm outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        /></label>
                        <span
                            v-if="orderedQuantityProblem(item.quantity_ordered)"
                            class="mt-1 block text-xs text-destructive"
                            data-testid="plan-quantity-problem"
                            >{{
                                orderedQuantityProblem(item.quantity_ordered)
                            }}</span
                        >
                        <label class="text-xs"
                            ><span>Clinical instruction</span
                            ><input
                                v-model="item.clinical_instruction"
                                maxlength="2000"
                                class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 text-sm outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        /></label>
                    </div>
                </div>
                <p
                    v-if="!form.medicines.length && !form.services.length"
                    class="text-sm text-muted-foreground"
                >
                    Nothing in the plan yet.
                </p>
            </div>
        </fieldset>
        <div
            class="sticky bottom-0 z-10 shrink-0 space-y-2 bg-card px-1 pt-2 pb-1"
            data-testid="consultation-treatment-actions"
        >
            <p
                v-for="warning in packageWarnings"
                :key="warning"
                class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                data-testid="package-warning"
                role="status"
            >
                {{ warning }}
            </p>
            <PanelMedicineWarnings
                :warnings="panelCheck.warnings.value"
                place="summary"
            />
            <InputError :message="formError" />
            <p
                v-if="plan.checkout?.route === 'billing'"
                class="text-sm text-muted-foreground"
            >
                Consultation closed — awaiting Billing.
            </p>
            <InputError :message="Object.values(reopenForm.errors)[0]" />
            <!-- Prototype (owner, 21 Dec 2026): no save bar; Save shows only while the plan has unsaved changes. -->
            <div
                v-if="
                    plan.checkout?.canReopen || form.isDirty || form.processing
                "
                class="flex flex-wrap justify-end gap-2"
            >
                <!-- UI-P0-6 (owner pick A, 16 Dec 2026): the destructive action is a quiet red button at the far end, never beside the main one in the same look. -->
                <Button
                    v-if="plan.checkout?.canReopen"
                    variant="ghost"
                    class="mr-auto text-destructive"
                    :disabled="reopenForm.processing"
                    @click="reopenCheckout"
                    ><LockOpen class="size-4" />Reopen consultation</Button
                >
                <!-- Page review 20 (owner, 8 Dec 2026): Complete consultation is one button, in the page's finish bar. -->
                <Button
                    type="button"
                    :variant="
                        treatmentSaveButtonVariant(plan.canCompleteConsultation)
                    "
                    :disabled="form.processing || !plan.canSave"
                    @click="save()"
                    ><LoaderCircle
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />{{
                        form.processing ? 'Saving…' : 'Save Treatment Plan'
                    }}</Button
                >
            </div>
        </div>
        <OperationalConfirmDialog
            :open="deleting !== null"
            title="Delete phrase?"
            description="It leaves the list for every doctor. Medicine orders already saved keep their text."
            :hero="{
                label: 'Prescribing phrase',
                value: deleting?.en ?? '',
                detail: 'Added by a doctor',
            }"
            confirm-label="Delete"
            processing-label="Deleting…"
            destructive
            :processing="deleteBusy"
            :error="deleteError"
            @update:open="(open) => !open && (deleting = null)"
            @confirm="confirmDelete"
        />
        <OperationalConfirmDialog
            v-model:open="sendOpen"
            title="Complete consultation?"
            :description="
                plan.medicines.length > 0
                    ? 'This will send the current Treatment Plan to Dispensary for medicine preparation. You can continue the consultation only if the case is returned from Dispensary.'
                    : 'This will complete the current consultation and send the Patient to Billing. No physical Dispensary handoff or stock movement is required.'
            "
            :hero="{
                label: 'Patient',
                value: patientName,
                detail: `${queueNumber} · goes to ${plan.medicines.length > 0 ? 'Dispensary' : 'Billing'}`,
            }"
            confirm-label="Complete Consultation"
            processing-label="Completing…"
            :processing="sendForm.processing"
            :error="Object.values(sendForm.errors)[0]"
            @confirm="sendToDispensary"
        >
            <div
                v-for="(service, index) in plan.services"
                :key="service.publicId"
                class="space-y-2 border-t py-2 text-sm"
            >
                <p>
                    {{ service.displayName }} · Ordered
                    {{ service.quantityOrdered }} {{ service.unit }}
                </p>
                <label :for="`performed-${service.publicId}`"
                    >Service disposition</label
                >
                <OperationalSelect
                    :id="`performed-${service.publicId}`"
                    v-model="sendForm.service_deliveries[index].disposition"
                    label="Service disposition"
                    :options="dispositionOptions"
                />
                <label
                    v-if="
                        sendForm.service_deliveries[index].disposition ===
                        'performed'
                    "
                    class="block"
                    ><span>Performed quantity</span
                    ><input
                        v-model="
                            sendForm.service_deliveries[index]
                                .quantity_performed
                        "
                        inputmode="decimal"
                        class="ml-2 h-9 w-24 rounded-md border border-input bg-card px-2 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                /></label>
            </div>
            <p
                v-if="servicesReset"
                class="text-xs text-muted-foreground"
                data-testid="services-reconfirm"
            >
                Services changed. Please confirm each one again.
            </p>
        </OperationalConfirmDialog>
    </section>
</template>

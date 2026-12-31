import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const publicForm = read('resources/js/pages/PublicCheckIn/Show.vue');
const status = read('resources/js/pages/PublicCheckIn/Status.vue');
const review = read('resources/js/pages/RegistrationReview/Show.vue');
const links = read('resources/js/components/settings/CheckInLinks.vue');
const appBootstrap = read('resources/js/app.ts');
const documentShell = read('resources/views/app.blade.php');

test('frontend bootstrap reads the initial Inertia page via the shared helper', () => {
    assert.ok(
        appBootstrap.includes(
            "import { readInitialInertiaPage } from '@/lib/inertia-bootstrap';",
        ),
    );
    assert.ok(
        appBootstrap.includes('const initialPage = readInitialInertiaPage();'),
    );
    // The old dual-markup parsing this bootstrap used to do inline (a
    // `dataset.page` attribute on #app, or a `script[data-page="app"]` text
    // node) is gone - `@inertiajs/core`'s own getInitialPageFromDOM() is now
    // the single source of truth, and it only recognises the current
    // `<script data-page="..." type="application/json">` markup that
    // `<x-inertia::app />` renders.
    assert.ok(!appBootstrap.includes('initialPageElement?.dataset.page'));
    assert.ok(!appBootstrap.includes('initialPageScript?.textContent'));
});

test('mobile intake has the approved patient and guardian journey', () => {
    for (const expected of [
        'Mula Daftar',
        'Saya pesakit',
        'Saya penjaga',
        'Maklumat pesakit',
        'consent_confirmed',
        'guardian_attestation',
        'visit_purpose',
        'chief_complaint',
        'complaint_duration',
        'Jika anda mengalami sesak nafas teruk',
        'min-h-svh',
        'validationSummary',
        'aria-live="assertive"',
    ]) {
        assert.ok(publicForm.includes(expected), expected);
    }

    assert.ok(publicForm.includes('<DateField'));
    assert.ok(publicForm.includes('type="tel"'));
    assert.ok(!publicForm.includes('localStorage'));
    assert.ok(!publicForm.includes('sessionStorage'));
});

test('mobile intake is single-flight and retains safe back, refresh, and polling behaviour', () => {
    assert.ok(publicForm.includes('if (!session.value || submitting.value)'));
    assert.ok(publicForm.includes(':disabled="submitting"'));
    assert.ok(publicForm.includes("submitting ? 'Menghantar…'"));
    assert.ok(publicForm.includes('const back = () =>'));
    assert.ok(status.includes('router.reload'));
    assert.ok(status.includes("only: ['status']"));
    assert.ok(status.includes('window.setInterval(refresh, 10_000)'));
    assert.ok(status.includes('window.clearInterval(timer)'));
});

test('public bearers are exchanged without entering request targets or browser storage', () => {
    assert.ok(documentShell.includes("window.location.hash.startsWith('#')"));
    assert.ok(documentShell.includes('window.history.replaceState'));
    assert.ok(documentShell.includes('exchange_attempt_cookie'));
    assert.ok(documentShell.includes('document.cookie'));
    assert.ok(documentShell.includes('Max-Age=300; SameSite=Lax'));
    assert.ok(documentShell.includes('__KPOnePublicIntakeExchangeToken'));
    assert.ok(documentShell.includes('__KPOnePublicIntakeExchangeAttempted'));
    assert.ok(
        documentShell.includes(
            "window.location.hash !== '' || window.location.search !== ''",
        ),
    );
    assert.ok(
        documentShell.indexOf('window.history.replaceState') <
            documentShell.indexOf('@vite'),
    );
    assert.ok(
        publicForm.includes('delete window.__KPOnePublicIntakeExchangeToken'),
    );
    assert.ok(
        publicForm.includes(
            'delete window.__KPOnePublicIntakeExchangeAttempted',
        ),
    );
    assert.ok(publicForm.includes("exchangeAttempted && rawToken === ''"));
    assert.ok(
        publicForm.indexOf('session.value = null') <
            publicForm.indexOf("exchangeAttempted && rawToken === ''"),
    );
    assert.ok(
        publicForm.indexOf('branch.value = null') <
            publicForm.indexOf("exchangeAttempted && rawToken === ''"),
    );
    assert.ok(
        publicForm.indexOf('delete window.__KPOnePublicIntakeExchangeToken') <
            publicForm.indexOf('if (session.value)'),
    );
    assert.ok(publicForm.includes("request('/check-in/exchange'"));
    assert.ok(publicForm.includes("request('/check-in/intakes'"));
    assert.ok(
        publicForm.includes("window.location.replace('/check-in/status')"),
    );
    assert.ok(!publicForm.includes('/status/'));
    assert.ok(!publicForm.includes('status_receipt'));
    assert.ok(!publicForm.includes('idempotency_key'));
    assert.ok(!publicForm.includes('window.location.pathname.split'));
    assert.ok(!publicForm.includes('localStorage'));
    assert.ok(!publicForm.includes('sessionStorage'));
});

test('secure status surface exposes queue state without internal identifiers', () => {
    assert.ok(status.includes('status.queueNumber'));
    assert.ok(status.includes("only: ['status']"));
    assert.ok(status.includes('name="referrer" content="no-referrer"'));
    assert.ok(!status.includes('patientId'));
    assert.ok(!status.includes('visitId'));
    assert.ok(!status.includes('localStorage'));
});

test('status page card cannot be widened by a truncated branch address on a phone', () => {
    const main = status.match(/<main\s+class="([^"]+)"/)[1].split(/\s+/);
    assert.ok(main.includes('grid'));
    assert.ok(
        main.includes('grid-cols-1'),
        'the centred grid needs a shrinkable minmax(0, 1fr) column',
    );
    const card = status
        .split('<main')[1]
        .match(/<section\s+class="([^"]+)"/)[1]
        .split(/\s+/);
    assert.ok(card.includes('w-full'));
    assert.ok(card.includes('min-w-0'));
    assert.match(status, /class="truncate text-xs text-zinc-500"/);
});

test('staff review makes conversion explicit and keeps duplicate candidates internal', () => {
    // Page review 13 (owner, 7 Dec 2026, layout A): the duplicate step is "Patient record" in the Accept panel.
    assert.ok(review.includes('Patient record'));
    assert.ok(review.includes('duplicateCandidates'));
    assert.match(review, /Accept and add to\s+queue/);
    assert.match(
        review,
        /creates or matches\s+the patient, the visit and the queue entry in one step/,
    );
    // Rebuild page 5 (owner, 22 Dec 2026): the prototype footer says "Ask patient to fix".
    assert.match(review, /Ask patient\s+to fix/);
});

test('QR coverage stays patient-reported until the CA separately confirms it', () => {
    assert.ok(
        publicForm.includes(
            'panelOptions: Array<{ id: number; name: string }>',
        ),
    );
    assert.ok(publicForm.includes('Maklumat ini diberikan oleh anda'));
    assert.ok(publicForm.includes('coverage_member_reference'));
    const patientDetailsStep = publicForm
        .split('<section v-if="step === 2"')[1]
        .split('<section v-if="step === 3"')[0];
    const guardianStep = publicForm
        .split('<section v-if="step === 3"')[1]
        .split('<section v-if="step === 4"')[0];
    const coverageStep = publicForm
        .split('<section v-if="step === 4"')[1]
        .split('<form\n                    v-if="step === 5"')[0];
    assert.ok(patientDetailsStep);
    assert.ok(guardianStep);
    assert.ok(coverageStep);
    assert.doesNotMatch(patientDetailsStep, /form\.coverage_type/);
    assert.doesNotMatch(guardianStep, /form\.coverage_type/);
    assert.match(coverageStep, /:disabled=/);
    assert.match(coverageStep, /!form\.coverage_type/);
    // Page review 13 (owner, 7 Dec 2026, layout A): the patient's own answer is in the Visit part on the left; the
    // CA's check is the Payment check in the Accept panel; Visit and queue stays free of coverage.
    const section = (from, to) =>
        review.split(`id="${from}"`)[1].split(`id="${to}"`)[0];
    const visitDetails = section('review-visit', 'review-paying');
    const paymentCheck = section('review-paying', 'review-record');
    // Rebuild page 5 (owner, 22 Dec 2026): Visit and queue is the accept form; it ends where the form ends.
    const visitAndQueue = review
        .split('id="review-queue"')[1]
        .split('</form>')[0];
    // Rebuild page 5 (owner, 22 Dec 2026): the patient's answer is the "Paying (patient says)" tile; its edit
    // field stays in the correction form.
    assert.ok(review.includes("k: 'Paying (patient says)'"));
    assert.ok(review.includes('label="Patient-reported coverage"'));
    assert.doesNotMatch(visitDetails, /coverage_verified/);
    assert.ok(paymentCheck.includes('Verified coverage'));
    assert.ok(paymentCheck.includes('coverage_verified'));
    assert.doesNotMatch(visitAndQueue, /coverage|member reference|Panel/i);
    assert.doesNotMatch(
        review,
        /Maklumat|Tujuan lawatan|Sahkan &amp;|Vaksin|Lain-lain/,
    );
    assert.ok(review.includes('Verified member reference (if available)'));
    assert.ok(review.includes('I confirmed the coverage above'));
    assert.ok(review.includes('acceptance.errors.coverage_verified'));
    assert.match(review, /coverage_type:\s*''/);
});

test('branch link management renders QR locally and reports expiry', () => {
    assert.ok(links.includes('activeQr.qrDataUri'));
    // The poster holds the clinic's own QR image and fonts; nothing is fetched from outside.
    assert.doesNotMatch(
        read('resources/js/lib/check-in-poster.ts'),
        /https?:\/\/(?!www\.w3\.org)/,
    );
    assert.ok(links.includes('expiresAt'));
    assert.ok(
        !links.includes(
            'external QR service.</p>\n                    QR generation',
        ),
    );
});

test('registration navigation and visit controls remain operationally compact', () => {
    const sidebar = read('resources/js/components/AppSidebar.vue');
    const registrationCreate = read(
        'resources/js/pages/Registration/Create.vue',
    );
    const registrationEdit = read('resources/js/pages/Registration/Edit.vue');
    const operationalSelect = read(
        'resources/js/components/ui/select/OperationalSelect.vue',
    );

    const registration = read('resources/js/pages/Registration/Index.vue');
    const qrTable = read(
        'resources/js/components/registration/QrIntakeTable.vue',
    );

    assert.ok(!sidebar.includes("href: '/registration-review'"));
    assert.ok(registration.includes("label: 'Check-in requests'"));
    assert.ok(registration.includes('props.qrIntakes.pendingCount'));
    // Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): each row's link reads "Review" like the
    // prototype, and the list is one prototype grid card (no DisclosureText, no separate phone card list).
    assert.ok(qrTable.includes(':aria-label="verifyLabel(item)"'));
    assert.ok(!qrTable.includes('Ellipsis'));
    assert.ok(qrTable.includes('Data Purged'));

    for (const source of [registrationCreate, registrationEdit]) {
        assert.doesNotMatch(source, /:options="doctorOptions"\s*\/>\s*>/);
        assert.match(source, /OperationalSelect/);
    }

    // Clean Look port (owner, 4 Dec 2026): compact choice chips, 40 px on desktop.
    // Owner, 7 Dec 2026: every pill choice slides (SlidingPill).
    assert.match(
        registrationCreate,
        /const choiceClass = [^;]*min-h-11 [^;]*rounded-full[^;]*lg:min-h-8/,
    );
    assert.match(operationalSelect, /class="min-w-0 w-full"/);
});

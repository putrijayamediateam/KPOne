import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AuthSimpleLayout from '@/layouts/auth/AuthSimpleLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import ClinicLayout from '@/layouts/ClinicLayout.vue';
import IssuedCopyLayout from '@/layouts/IssuedCopyLayout.vue';
import PublicCheckInLayout from '@/layouts/PublicCheckInLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { installBackTrail } from '@/lib/back-trail';
import { initializeFlashToast } from '@/lib/flashToast';
import { installAuthenticationHistoryBoundary } from '@/lib/inertia-auth-history-boundary';
import { readInitialInertiaPage } from '@/lib/inertia-bootstrap';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const initialPage = readInitialInertiaPage();
const authenticationHistory = installAuthenticationHistoryBoundary(
    router,
    initialPage,
);

if (authenticationHistory.ready) {
    installBackTrail(router, initialPage.url, appName);
    router.on('navigate', (event) => {
        authenticationHistory.boundary?.acceptServerPage(event.detail.page);
    });

    createInertiaApp({
        page: initialPage,
        title: (title) => (title ? `${title} - ${appName}` : appName),
        layout: (name) => {
            switch (true) {
                case name === 'Welcome':
                case name === 'Dispensary/Labels':
                case name === 'HR/EaForm':
                case name === 'HR/Payslip':
                case name === 'HR/Letter':
                case name === 'Inventory/PurchaseOrderPrint':
                case name === 'Inventory/ControlledRegisterPrint':
                case name === 'PanelClaims/Pack':
                case name === 'QueueDisplay/Screen':
                    return null;
                // Page review 36: an issued invoice or receipt sits between the patient and its copies; only the paper prints.
                case name === 'Billing/Print':
                    return IssuedCopyLayout;
                case name.startsWith('PublicCheckIn/'):
                case name.startsWith('Careers/'):
                    return PublicCheckInLayout;
                // Demo port: the sign-in page keeps the split brand panel; the password pages are one centred card.
                case name === 'auth/Login':
                    return AuthLayout;
                case name.startsWith('auth/'):
                    return AuthSimpleLayout;
                // Dispensary settings is a tab of Settings > Clinic settings > Consultation.
                case name === 'Dispensary/Settings':
                    return [AdminLayout, SettingsLayout];
                case name.startsWith('Registration/'):
                case name.startsWith('Queue/'):
                case name.startsWith('Patient/'):
                case name.startsWith('Clinical/'):
                case name.startsWith('Dispensary/'):
                case name.startsWith('Billing/'):
                case name.startsWith('Clinic/'):
                // Classic only (CO-1): the department spaces and the Me home sit in the Classic clinic layout.
                case name.startsWith('Spaces/'):
                    return ClinicLayout;
                default:
                    return [AdminLayout, SettingsLayout];
            }
        },
        progress: {
            color: '#4B5563',
        },
    });

    // This will set light / dark mode on page load...
    initializeTheme();

    // This will listen for flash toast data from the server...
    initializeFlashToast();
}

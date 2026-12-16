export type WorkspaceNavigationCapabilities = {
    clinicManagement: boolean;
    businessDetails: boolean;
    registration: boolean;
    registrationReview: boolean;
    consultation: boolean;
    inventory: boolean;
    medicineCatalogue: boolean;
    clinicalServiceCatalogue: boolean;
    paymentMethods: boolean;
    panelSettings: boolean;
    catalogueSettings: boolean;
    consultationSettings: boolean;
    billingApprovalLimits: boolean;
    paymentReconciliations: boolean;
    patientRecords: boolean;
    panelWork: boolean;
    panelClaims: boolean;
    panelInvoices: boolean;
    financeWork: boolean;
    staff: boolean;
    branches: boolean;
    accessControl: boolean;
    auditLogs: boolean;
    publicCheckInLinks: boolean;
    queueDisplay: boolean;
    queueDisplayScreen: boolean;
    insights: boolean;
};

export type WorkspaceDestination = {
    key: keyof WorkspaceNavigationCapabilities;
    label: string;
    description: string;
    href: string;
    icon: 'activity' | 'building' | 'clipboard' | 'file' | 'shield' | 'users';
};

export type WorkspaceDestinationGroup = {
    label: string;
    destinations: WorkspaceDestination[];
};

const destinations: Record<
    keyof WorkspaceNavigationCapabilities,
    WorkspaceDestination
> = {
    clinicManagement: {
        key: 'clinicManagement',
        label: 'Clinic Management',
        description: 'Open clinic settings and authorized management screens.',
        href: '/clinic-management',
        icon: 'building',
    },
    businessDetails: {
        key: 'businessDetails',
        label: 'Business details',
        description:
            'Manage clinic identity, contact details and the shared logo.',
        href: '/business-details',
        icon: 'building',
    },
    registration: {
        key: 'registration',
        label: 'Patient Registration',
        description: 'Register visits and manage the active clinic board.',
        href: '/registration',
        icon: 'clipboard',
    },
    registrationReview: {
        key: 'registrationReview',
        label: 'Online Check-in Requests',
        description:
            'Review patients who checked in by QR before they join the queue.',
        href: '/registration-review',
        icon: 'clipboard',
    },
    consultation: {
        key: 'consultation',
        label: 'Consultation',
        description: 'Open the doctor queue and consultation workspace.',
        href: '/queue',
        icon: 'activity',
    },
    inventory: {
        key: 'inventory',
        label: 'Procurement & Inventory',
        description: 'Review branch stock, batches, expiry and movements.',
        href: '/inventory',
        icon: 'clipboard',
    },
    medicineCatalogue: {
        key: 'medicineCatalogue',
        label: 'Medicine catalogue',
        description: 'Create and manage the organisation Medicine catalogue.',
        href: '/medicines',
        icon: 'clipboard',
    },
    clinicalServiceCatalogue: {
        key: 'clinicalServiceCatalogue',
        label: 'Clinical service catalogue',
        description:
            'Create and manage clinical services available for ordering.',
        href: '/clinical-services',
        icon: 'clipboard',
    },
    paymentMethods: {
        key: 'paymentMethods',
        label: 'Payment methods',
        description:
            'Configure organisation payment methods available at checkout.',
        href: '/payment-methods',
        icon: 'file',
    },
    panelSettings: {
        key: 'panelSettings',
        label: 'Panel Setup',
        description:
            'Manage Panels: contact, verification link and claim due rule.',
        href: '/checkout-settings',
        icon: 'file',
    },
    consultationSettings: {
        key: 'consultationSettings',
        label: 'Consultation settings',
        description: 'Manage preset diagnosis names for the organisation.',
        href: '/consultation-settings',
        icon: 'clipboard',
    },
    catalogueSettings: {
        key: 'catalogueSettings',
        label: 'Inventory and services settings',
        description: 'Manage shared catalogue settings and supplier contacts.',
        href: '/inventory-services-settings/suppliers',
        icon: 'clipboard',
    },
    billingApprovalLimits: {
        key: 'billingApprovalLimits',
        label: 'Approval Limits',
        description:
            'Set branch-specific approval limits for Panel and Pay later.',
        href: '/billing-approval-limits',
        icon: 'file',
    },
    paymentReconciliations: {
        key: 'paymentReconciliations',
        label: 'Card Terminal Reconciliation',
        description:
            'Compare the terminal closing summary with recorded KPJaya payments.',
        href: '/payment-reconciliations',
        icon: 'file',
    },
    patientRecords: {
        key: 'patientRecords',
        label: 'Patient records',
        description: 'Find and review authorized Patient records.',
        href: '/patients',
        icon: 'users',
    },
    panelWork: {
        key: 'panelWork',
        label: 'Panel responsibility',
        description: 'Review current Panel responsibility requests.',
        href: '/panel-responsibility',
        icon: 'file',
    },
    panelClaims: {
        key: 'panelClaims',
        label: 'Claim Management',
        description:
            'Prepare claim packs, record Panel responses and track remittances.',
        href: '/panel-claims',
        icon: 'file',
    },
    panelInvoices: {
        key: 'panelInvoices',
        label: 'Panel invoices',
        description:
            'Filter invoices billed to a Panel and download them as a CSV file.',
        href: '/panel-invoices',
        icon: 'file',
    },
    financeWork: {
        key: 'financeWork',
        label: 'Billing Desk',
        description: 'Review invoices and outstanding balances.',
        href: '/financial-work',
        icon: 'file',
    },
    staff: {
        key: 'staff',
        label: 'Staff',
        description: 'Review Staff within your authorized scope.',
        href: '/staff',
        icon: 'users',
    },
    branches: {
        key: 'branches',
        label: 'Branches',
        description: 'Review available clinic locations.',
        href: '/branches',
        icon: 'building',
    },
    accessControl: {
        key: 'accessControl',
        label: 'User Access Management',
        description: 'Review roles and permissions.',
        href: '/access-control',
        icon: 'shield',
    },
    auditLogs: {
        key: 'auditLogs',
        label: 'Audit logs',
        description: 'Review administrative and security activity.',
        href: '/audit-logs',
        icon: 'file',
    },
    publicCheckInLinks: {
        key: 'publicCheckInLinks',
        label: 'Check-in QR Links',
        description: 'Manage branch Check-in QR Links.',
        href: '/public-checkin-links',
        icon: 'building',
    },
    queueDisplay: {
        key: 'queueDisplay',
        label: 'Waiting-room Display Settings',
        description:
            'Rooms, posters, video and scrolling text for the waiting-room TV.',
        href: '/queue-display-settings',
        icon: 'building',
    },
    queueDisplayScreen: {
        key: 'queueDisplayScreen',
        label: 'Waiting-room Display',
        description: 'Open the waiting-room TV screen for this branch.',
        href: '/queue-display',
        icon: 'activity',
    },
    insights: {
        key: 'insights',
        label: 'Business Analysis',
        description: 'Review today’s clinic sales and operations overview.',
        href: '/insights/today',
        icon: 'activity',
    },
};

const available = (
    capabilities: WorkspaceNavigationCapabilities,
    keys: (keyof WorkspaceNavigationCapabilities)[],
) => keys.filter((key) => capabilities[key]).map((key) => destinations[key]);

export const mainMenuGroups = (
    capabilities: WorkspaceNavigationCapabilities,
): WorkspaceDestinationGroup[] =>
    [
        {
            label: 'Business Analysis',
            destinations: available(capabilities, ['insights']),
        },
        {
            label: 'Clinic Operations',
            destinations: available(capabilities, [
                'registration',
                'consultation',
                'inventory',
                'queueDisplayScreen',
            ]),
        },
        {
            label: 'Reference Data',
            destinations: available(capabilities, [
                'medicineCatalogue',
                'clinicalServiceCatalogue',
                'catalogueSettings',
                'consultationSettings',
            ]),
        },
        {
            label: 'Patients',
            destinations: available(capabilities, ['patientRecords']),
        },
        {
            label: 'Panel',
            destinations: available(capabilities, [
                'panelClaims',
                'panelWork',
                'panelInvoices',
                'panelSettings',
            ]),
        },
        {
            label: 'Finance',
            destinations: available(capabilities, [
                'financeWork',
                'paymentMethods',
                'billingApprovalLimits',
                'paymentReconciliations',
            ]),
        },
        {
            label: 'Administration',
            destinations: available(capabilities, [
                'clinicManagement',
                'businessDetails',
                'staff',
                'branches',
                'accessControl',
                'auditLogs',
                'publicCheckInLinks',
                'queueDisplay',
            ]),
        },
    ].filter((group) => group.destinations.length > 0);

export const headerDestinations = (
    capabilities: WorkspaceNavigationCapabilities,
    context: 'clinic' | 'admin',
): WorkspaceDestination[] => {
    // Preserve the existing display-only account's two shell menus exactly.
    const displayOnly =
        capabilities.queueDisplayScreen &&
        ![
            'insights',
            'registration',
            'consultation',
            'inventory',
            'patientRecords',
            'panelClaims',
            'panelWork',
            'financeWork',
            'queueDisplay',
            'paymentMethods',
            'billingApprovalLimits',
            'accessControl',
            'auditLogs',
            'publicCheckInLinks',
        ].some(
            (key) => capabilities[key as keyof WorkspaceNavigationCapabilities],
        );

    if (displayOnly) {
        return available(
            capabilities,
            context === 'clinic'
                ? ['queueDisplayScreen']
                : ['staff', 'branches', 'queueDisplayScreen'],
        );
    }

    const keys: (keyof WorkspaceNavigationCapabilities)[] = [];

    // Presentation only: every resulting destination still needs its existing capability.
    if (capabilities.financeWork && capabilities.billingApprovalLimits) {
        keys.push('insights', 'financeWork');
    } else {
        if (capabilities.financeWork) {
            keys.push(
                'insights',
                'financeWork',
                'inventory',
                'paymentReconciliations',
            );
        }

        if (capabilities.panelClaims || capabilities.panelWork) {
            keys.push('panelClaims', 'panelWork', 'panelInvoices', 'insights');
        }

        const clinical =
            capabilities.registration ||
            capabilities.consultation ||
            capabilities.patientRecords;

        if (clinical) {
            keys.push(
                ...(capabilities.inventory
                    ? ([
                          'registration',
                          'consultation',
                          'inventory',
                          'patientRecords',
                      ] as const)
                    : ([
                          'consultation',
                          'registration',
                          'patientRecords',
                          'insights',
                      ] as const)),
            );
        } else if (capabilities.inventory && !capabilities.financeWork) {
            keys.push('insights', 'inventory');
        }

        // ROLE-1 (Design, 21 Nov 2026): the audit log is read-only for some finance and panel roles; reading it is not daily
        // work, so only the people and access administrators (who hold access control) get the Staff item.
        if (capabilities.accessControl) {
            keys.push('insights', 'staff');
        }

        if (keys.length === 0) {
            keys.push('insights');
        }
    }

    // Reserve the final position for the hub; overflow destinations remain there.
    const items = available(capabilities, [...new Set(keys)]).slice(
        0,
        capabilities.clinicManagement ? 5 : 6,
    );

    return [...items, ...available(capabilities, ['clinicManagement'])];
};

const pathname = (url: string): string => url.split(/[?#]/, 1)[0] ?? '';

export const isWorkspaceDestinationActive = (
    currentUrl: string,
    destinationHref: string,
): boolean => {
    const currentPath = pathname(currentUrl);
    const destinationPath = pathname(destinationHref);

    return (
        currentPath === destinationPath ||
        (destinationPath !== '/dashboard' &&
            currentPath.startsWith(`${destinationPath}/`))
    );
};

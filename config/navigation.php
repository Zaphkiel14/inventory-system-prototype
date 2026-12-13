<?php

/*
|--------------------------------------------------------------------------
| Navigation Map
|--------------------------------------------------------------------------
|
| Drives the breadcrumbs in the app header. Each section lists its pages as
| route name => label. The section crumb becomes a dropdown of these pages
| for quick navigation. Add new pages here when you add new routes.
|
*/

return [

    'home' => ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'home'],

    'sections' => [

        'inventory' => [
            'label' => 'Inventory',
            'pages' => [
                'inventory.stocks' => 'Inventory Stock',
                'inventory.receiving' => 'Receiving',
                'inventory.adjustments' => 'Adjustments',
                'inventory.items' => 'Items',
                'inventory.categories' => 'Categories',
                'inventory.suppliers' => 'Suppliers',
            ],
        ],

        'requisitions' => [
            'label' => 'Requisitions',
            'pages' => [
                'requisitions.requests' => 'Requests',
                'requisitions.approvals' => 'Approvals',
                'requisitions.issuances' => 'Issuances',
            ],
        ],

        'property-management' => [
            'label' => 'Property Management',
            'pages' => [
                'property-management.register' => 'Property Register',
                'property-management.ics' => 'Inventory Custodian Slips',
                'property-management.par' => 'Property Acknowledgment Receipts',
                'property-management.tags' => 'Property Tags',
            ],
        ],

        'monitoring' => [
            'label' => 'Monitoring',
            'pages' => [
                'monitoring.reports' => 'Reports',
                'monitoring.stock-monitoring' => 'Stock Monitoring',
                'monitoring.expiration-monitoring' => 'Expiration Monitoring',
                'monitoring.transaction-history' => 'Transaction History',
                'monitoring.stock-reconciliation' => 'Stock Reconciliation',
                'monitoring.audit-logs' => 'Audit Logs',
            ],
        ],

        'configurations' => [
            'label' => 'Configurations',
            'pages' => [
                'configurations.storage-locations' => 'Storage Locations',
                'configurations.property-settings' => 'Property Settings',
                'configurations.sticker-profiles' => 'Sticker Profiles',
            ],
        ],

        // Admin-only: Breadcrumbs hides pages whose route the user can't pass.
        // A one-page section shows only the page crumb (Dashboard > Users).
        'users' => [
            'label' => 'Users',
            'pages' => [
                'users.index' => 'Users',
            ],
        ],

        // The onboarding tour is one page, so the trail is Dashboard > Onboarding.
        'onboarding' => [
            'label' => 'Onboarding',
            'pages' => [
                'onboarding.tour' => 'Onboarding',
            ],
        ],

        'settings' => [
            'label' => 'Settings',
            'pages' => [
                'profile.edit' => 'Profile',
                'appearance.edit' => 'Appearance',
                'security.edit' => 'Security',
            ],
        ],

    ],

];

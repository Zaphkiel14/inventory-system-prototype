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
                'requisitions.index' => 'Requisitions',
            ],
        ],

        'property-management' => [
            'label' => 'Property Management',
            'pages' => [
                'property-management.register' => 'Property Register',
                'property-management.registration-requests' => 'Registration Requests',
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

        // The onboarding walkthrough is one page, so the trail is Dashboard > Walkthrough.
        'onboarding' => [
            'label' => 'Walkthrough',
            'pages' => [
                'onboarding.tour' => 'Walkthrough',
            ],
        ],

        // Guides are at manual.show, which Breadcrumbs reads as this page.
        'manual' => [
            'label' => 'User Manual',
            'pages' => [
                'manual.index' => 'User Manual',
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

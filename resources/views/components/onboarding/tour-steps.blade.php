{{--
Starts the driver.js spotlight tour for one onboarding step.

Usage (at the end of a steps/<key>.blade.php replica):
<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'receiving.add', 'title' => 'Receive stock', 'description' => 'Static copy only.'],
]" />

driver.js renders titles and descriptions as HTML, so every string here must be static copy written in
the view, never a record name or anything a user typed. The list is handed to Alpine with @js().

The tour opens on the real menu item (data-tour="nav.<key>") and closes on the "Open the real page"
and Next buttons in the tour header. Finishing the last popover calls $wire.complete().
--}}
@props(['step', 'steps' => []])

@php
    // Location-neutral copy: on phones the menu is a drawer and this popover is centred, so never say "sidebar".
    $navHint = match ($step->value) {
        'categories' => 'Find Categories under Inventory in the main menu.',
        'suppliers' => 'Find Suppliers under Inventory in the main menu.',
        'items' => 'Find Items under Inventory in the main menu.',
        'receiving' => 'Find Receiving under Inventory in the main menu.',
        'stocks' => 'Find Inventory Stock under Inventory in the main menu.',
        'adjustments' => 'Find Adjustments under Inventory in the main menu.',
        'storage-locations' => 'Find Storage Locations under Configurations in the main menu.',
        'requests', 'approvals', 'issuances' => 'This work is on the Requisitions page in the main menu.',
        'property-documents' => 'Find Property Acknowledgment Receipts and Inventory Custodian Slips under Property Management in the main menu.',
        'property-tags' => 'Find Property Tags under Property Management in the main menu.',
        'stock-monitoring' => 'Find Stock Monitoring under Monitoring in the main menu.',
        'expiration-monitoring' => 'Find Expiration Monitoring under Monitoring in the main menu.',
        'transaction-history' => 'Find Transaction History under Monitoring in the main menu.',
        'stock-reconciliation' => 'Find Stock Reconciliation under Monitoring in the main menu.',
        'reports' => 'Find Reports under Monitoring in the main menu.',
        'audit-logs' => 'Find Audit Logs under Monitoring in the main menu.',
        'users' => 'Find Users near the bottom of the main menu.',
        default => 'Find this page in the main menu.',
    };

    $tour = [
        [
            // Requests, approvals and issuances share one menu item.
            'anchor' => 'nav.'.(in_array($step->value, ['requests', 'approvals', 'issuances'], true) ? 'requisitions' : $step->value),
            'title' => $step->label(),
            'description' => $navHint.' The screen below is a demo copy, so feel free to look around.',
            'side' => 'right',
        ],
        ...$steps,
        [
            'anchor' => 'tour.real-page',
            'title' => 'Try the real page',
            'description' => 'Ready to do it for real? This opens the live page. Nothing you saw here was saved.',
            'side' => 'bottom',
            'align' => 'end',
        ],
        [
            'anchor' => 'tour.next',
            'title' => 'Next step',
            'description' => 'Finish this popover to move on to the next module. Once the walkthrough is closed, Back and All steps up here take you to any module, and you can replay the walkthrough from your user menu or Settings at any time.',
            'side' => 'bottom',
            'align' => 'end',
        ],
    ];
@endphp

<div class="hidden" aria-hidden="true"
    x-data="onboardingTour(@js(['steps' => $tour, 'completeOnFinish' => true, 'doneText' => 'Next step']))"
    x-on:onboarding-tour-replay.window="start()"></div>

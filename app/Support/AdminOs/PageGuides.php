<?php

namespace App\Support\AdminOs;

/**
 * The short guide shown at the top of each Caval OS page: what the page
 * is for, and the steps to get the usual job done. Keyed by route name.
 * Plain words only: staff should never need to ask what a page does.
 */
final class PageGuides
{
    public const GUIDES = [
        'os.dashboard' => [
            'Your starting point each day.',
            [
                'Work through "To do" from the top: the most urgent things come first.',
                'Click any item to go straight to where it gets done.',
                'When "To do" is empty, check today\'s visits are on track.',
            ],
        ],
        'os.schedule' => [
            'This week\'s visits, the shifts that still need a caregiver, and who is free each day.',
            [
                'Check "Shifts without a caregiver" first. Click "Find a caregiver" to choose someone.',
                'Use the arrows to look at other weeks, or pick one caregiver to see only their week.',
                'Click a visit to see its check-in, notes and readings.',
            ],
        ],
        'os.visits.index' => [
            'Every visit day by day, and anything during a visit that needs a coordinator.',
            [
                'Deal with "Needs a coordinator" first: concerns, safety alerts and arrivals the family did not confirm.',
                'For a concern: click "Acknowledge" (the family is told), then "Resolve" when it is handled.',
                'For an arrival not confirmed: call the patient, then choose "Caregiver was there" or "was NOT there".',
            ],
            'concerns.manage',
        ],
        'os.visits.show' => [
            'Everything about one visit: arrival, readings, tasks, medicines, notes and concerns.',
            [
                'Red readings are outside the normal range: read the caregiver\'s note and any concern.',
                'If something is wrong, message the family from Messages or call them.',
            ],
        ],
        'os.messages.index' => [
            'Conversations with families. "Awaiting reply" means the family is waiting for you.',
            [
                'Open a conversation marked "Awaiting reply".',
                'Type your answer at the bottom and press Send. The family gets it in the app.',
            ],
        ],
        'os.messages.show' => [
            'One conversation. Your reply goes to everyone in it, in their app.',
            ['Type at the bottom and press Send.'],
        ],
        'os.app-bookings.index' => [
            'Bookings made in the Cavalcare app. Each one needs a caregiver once it is paid.',
            [
                'Open bookings marked "Finding a caregiver".',
                'Pick a caregiver from the list and click "Send offer". They accept it in CavalPro.',
                'If nobody suits, click "Post as open shift" so any qualified caregiver can take it.',
            ],
            'schedule.manage',
        ],
        'os.app-bookings.show' => [
            'One app booking: who it is for, the plan, payment, and finding a caregiver.',
            [
                'Under "Qualified caregivers", choose the best match and click "Send offer".',
                'They have a short time to accept. If they don\'t, the next best caregiver is asked automatically.',
                'Nobody listed? Click "Post as open shift".',
            ],
            'schedule.manage',
        ],
        'os.bookings.index' => [
            'Bookings paid on the website, usecavalcare.com.',
            [
                '"Waiting for care details": paid, but the family has not filled in the care details form yet. The form link is in their payment email.',
                '"Care details received": open it and plan the care.',
                '"Never paid" (its own tab) means the family left the checkout. You can usually ignore these.',
            ],
        ],
        'os.bookings.show' => [
            'One website booking: what was booked, the payment and the care details the family sent.',
            ['To move the family into the app, click "Send app code". It goes to their email.'],
        ],
        'os.clients.index' => [
            'Everyone receiving care, with their family and health basics.',
            ['Search by name, or click a client to see their health details, bookings and family.'],
        ],
        'os.clients.show' => [
            'One client: allergies first, then health, bookings, family and emergency contacts.',
            ['Check the allergies box before planning any care.'],
        ],
        'os.caregivers.index' => [
            'All nurses and caregivers. "Verifying" means they sent documents for you to check.',
            [
                'Open a caregiver marked "Verifying".',
                'Look at each document, then click "Verify" or give a reason and "Reject".',
                'When every required check is verified, they can start taking shifts automatically.',
            ],
            'caregivers.verify',
        ],
        'os.caregivers.show' => [
            'One caregiver: their checks, availability, care types and profile.',
            [
                'For each check "Awaiting review": open the document, then Verify or Reject (with a reason).',
                'To stop someone taking shifts, use "Suspend" at the bottom and give the reason.',
            ],
            'caregivers.verify',
        ],
        'os.payouts.index' => [
            'What CavalCare owes each caregiver, and the payouts already made.',
            [
                'Pay the caregiver by bank transfer as usual.',
                'Click "Pay" next to their name, tick the visits, add the transfer reference and click "Record payout".',
                'Their app then shows those visits as paid.',
            ],
            'finance.manage',
        ],
        'os.payouts.show' => [
            'One caregiver\'s owed visits and payout history.',
            ['After paying them, tick the visits you paid for, add the transfer reference and click "Record payout".'],
            'finance.manage',
        ],
        'os.care-settings' => [
            'The caregiver pay share and the normal ranges that flag a vital-sign reading.',
            ['Change a figure and click "Save changes". New shift offers and new readings use it straight away.'],
        ],
        'os.apps' => [
            'Switches for the Cavalcare family app and the CavalPro caregiver app.',
            [
                'Change a switch and click "Save changes". The apps follow within a minute.',
                'Use "Show a banner" or "Close the app" for planned work, with a short message for users.',
            ],
        ],
    ];

    /**
     * The guide for a page. When the steps need a permission the person lacks, they see
     * what the page is for and who does the work, not steps they cannot take.
     *
     * @return array{0:string,1:string[]}|null
     */
    public static function for(?string $route, ?\App\Models\User $user = null): ?array
    {
        $g = $route ? (self::GUIDES[$route] ?? null) : null;
        if (! $g) {
            return null;
        }
        if (isset($g[2]) && $user && ! $user->can($g[2])) {
            return [$g[0], ['You can look at this page. The actions here are done by staff whose role allows them.']];
        }

        return [$g[0], $g[1]];
    }
}

<?php

return [
    'defaults' => [
        'onboarding' => [
            'slides' => [
                [
                    'id' => 'depot-pickup',
                    'title' => 'Waybill Pickup at the Depot',
                    'description' => 'Goods arrived at Keffi motor park or a transport depot? A vetted rider collects them and brings them directly to you.',
                    'icon' => 'depot',
                    'image_asset_id' => null,
                    'image_alt' => 'A depot building',
                ],
                [
                    'id' => 'transparent-pricing',
                    'title' => 'Transparent, Upfront Pricing',
                    'description' => 'Pay one clear delivery fee based strictly on distance and speed. No price surprises or informal negotiations.',
                    'icon' => 'price',
                    'image_asset_id' => null,
                    'image_alt' => 'Transparent delivery pricing',
                ],
                [
                    'id' => 'proof-pin-handshake',
                    'title' => 'Proof & PIN Handshake',
                    'description' => 'Waybill photos at collection, live status milestones, and release confirmed with your unique delivery PIN.',
                    'icon' => 'proof',
                    'image_asset_id' => null,
                    'image_alt' => 'Delivery verified with a PIN',
                ],
            ],

        ],
        'home' => [
            'announcement' => [
                'enabled' => false,
                'title' => '',
                'body' => '',
                'image_asset_id' => null,
                'image_alt' => '',
            ],
        ],
        'help' => [
            'faqs' => [],
            'contact' => [
                'phone' => '',
                'email' => '',
                'whatsapp_url' => '',
            ],
        ],
        'legal' => [
            'terms' => [
                'title' => 'Terms of service',
                'body' => '',
            ],
            'privacy' => [
                'title' => 'Privacy policy',
                'body' => '',
            ],
        ],
        'notifications' => [
            'awaiting_payment' => [
                'title' => 'Request received',
                'body' => 'Delivery request #{reference} has been saved and is awaiting payment.',
            ],
            'paid' => [
                'title' => 'Payment Confirmed',
                'body' => 'Payment received for delivery #{reference}. Assigning your rider now.',
            ],
            'rider_assigned' => [
                'title' => 'Rider Assigned',
                'body' => '{rider_name} is assigned to collect your waybill.',
            ],
            'at_depot' => [
                'title' => 'Rider at Depot',
                'body' => 'Your rider arrived at {depot_name} to collect your items.',
            ],
            'picked_up' => [
                'title' => 'Package Picked Up',
                'body' => 'Package collected and verified from depot. On the way to you!',
            ],
            'in_transit' => [
                'title' => 'Package In Transit',
                'body' => 'Rider is heading to your drop-off address at {dropoff_address}.',
            ],
            'arrived' => [
                'title' => 'Rider Has Arrived!',
                'body' => 'Your rider is outside! Provide delivery PIN {delivery_pin} to receive your package.',
            ],
            'delivered' => [
                'title' => 'Package Delivered',
                'body' => 'Delivery complete! Thank you for choosing Pikit.',
            ],
            'completed' => [
                'title' => 'Delivery completed',
                'body' => 'Delivery request #{reference} has been marked complete.',
            ],
            'disputed' => [
                'title' => 'Delivery needs attention',
                'body' => 'A support review has been opened for delivery #{reference}.',
            ],
            'failed_pickup' => [
                'title' => 'Pickup Issue at Depot',
                'body' => 'Rider could not pick up waybill #{waybill_number}. Our team is following up.',
            ],
            'failed_delivery' => [
                'title' => 'Delivery Failed',
                'body' => 'Could not complete delivery for #{reference}. Support has been notified.',
            ],
            'cancelled' => [
                'title' => 'Delivery Cancelled',
                'body' => 'Delivery request #{reference} has been cancelled.',
            ],
            'refunded' => [
                'title' => 'Refund Processed',
                'body' => 'A refund has been processed for delivery #{reference}.',
            ],
        ],
        'feature_flags' => [
            'home_announcements' => false,
            'help_center' => false,
            'legal_pages' => false,
        ],
    ],
    'demo_draft' => [
        'onboarding' => [
            'slides' => [
                [
                    'id' => 'depot-pickup',
                    'title' => 'Pickup from a Keffi depot',
                    'description' => 'Choose a supported motor park or depot, add your drop-off details, and request a rider to collect your waybill parcel.',
                    'icon' => null,
                    'image_asset_id' => 'c5a5a46d-4698-4d7b-a69b-fae856e73710',
                    'image_alt' => 'Original illustration of a depot and parcel',
                ],
                [
                    'id' => 'transparent-pricing',
                    'title' => 'See your price before checkout',
                    'description' => 'Review an itemized quote based on the configured base fee, distance, package size, and delivery speed before you pay.',
                    'icon' => null,
                    'image_asset_id' => 'de4ef42f-8fd5-49e9-9569-c939e1a6c712',
                    'image_alt' => 'Original illustration of an itemized delivery quote',
                ],
                [
                    'id' => 'proof-pin-handshake',
                    'title' => 'Confirm handoff with your PIN',
                    'description' => 'Follow job status updates and share your one-time delivery PIN with the rider only when your package is handed over.',
                    'icon' => null,
                    'image_asset_id' => '43e48a68-cf6a-4f22-a5a2-f3fd85cd98c1',
                    'image_alt' => 'Original illustration of a delivery PIN and parcel',
                ],
            ],
        ],
        'home' => [
            'announcement' => [
                'enabled' => false,
                'title' => 'Request a depot pickup in Keffi',
                'body' => 'Add your drop-off details, review the delivery quote, and follow your job status in the app.',
                'image_asset_id' => 'de4ef42f-8fd5-49e9-9569-c939e1a6c712',
                'image_alt' => 'Original illustration of an itemized delivery quote',
            ],
        ],
        'help' => [
            'faqs' => [
                [
                    'question' => 'What can I use Pikit for?',
                    'answer' => 'Request delivery of waybill goods from a supported motor park or depot to your chosen drop-off location in Keffi.',
                ],
                [
                    'question' => 'How is my delivery price calculated?',
                    'answer' => 'Before payment, the app shows an itemized quote using the configured base fee, depot-to-drop-off distance, package size, and selected delivery speed.',
                ],
                [
                    'question' => 'When should I share my delivery PIN?',
                    'answer' => 'Share your PIN only at handoff, after your package arrives. The rider enters it to confirm delivery.',
                ],
                [
                    'question' => 'Can I cancel a delivery?',
                    'answer' => 'Cancellation is available only at eligible job stages. Open your job details and use Cancel when that action is shown; the app does not allow cancellation after pickup has started.',
                ],
                [
                    'question' => 'How can I check delivery progress?',
                    'answer' => 'Open the job in the app to review its status timeline and see assigned rider details when available.',
                ],
            ],
            'contact' => [
                'phone' => '',
                'email' => '',
                'whatsapp_url' => '',
            ],
        ],
        'legal' => [
            'terms' => [
                'title' => 'Terms of service (draft)',
                'body' => 'SAMPLE — requires review and approval before publication.'."\n\n".
                    'Pikit helps customers request collection of waybill goods from supported depots and delivery to a specified drop-off location. The app displays an itemized quote before payment. Requests depend on available depot and rider operations. Cancellation is available only at eligible job stages shown in the app. Keep your delivery PIN private and share it only at handoff.'."\n\n".
                    'Before publishing, add approved terms covering service limits, pricing, cancellations, refunds, restricted goods, claims, and the correct support contact.',
            ],
            'privacy' => [
                'title' => 'Privacy policy (draft)',
                'body' => 'SAMPLE — verify against actual operations and obtain approval before publication.'."\n\n".
                    'Pikit may process Google profile details, phone number, pickup and drop-off details, waybill and goods descriptions, job status, payment references, device push tokens, delivery PINs, and rider-submitted proof photos. The app uses Paystack-hosted checkout for payments.'."\n\n".
                    'Before publishing, confirm the purposes and lawful bases for each data use, service-provider sharing, retention periods, security controls, user rights, and the approved support contact.',
            ],
        ],
        'notifications' => [
            'awaiting_payment' => [
                'title' => 'Request received',
                'body' => 'Delivery request #{reference} has been saved and is awaiting payment.',
            ],
            'paid' => [
                'title' => 'Payment confirmed',
                'body' => 'Payment received for delivery #{reference}. Your request is ready for rider assignment.',
            ],
            'rider_assigned' => [
                'title' => 'Rider assigned',
                'body' => '{rider_name} is assigned to collect your waybill.',
            ],
            'at_depot' => [
                'title' => 'Rider at depot',
                'body' => 'Your rider arrived at {depot_name} to collect your items.',
            ],
            'picked_up' => [
                'title' => 'Package picked up',
                'body' => 'Your package has been collected from the depot.',
            ],
            'in_transit' => [
                'title' => 'Package in transit',
                'body' => 'Your rider is heading to {dropoff_address}.',
            ],
            'arrived' => [
                'title' => 'Rider has arrived',
                'body' => 'Your rider has arrived. Share delivery PIN {delivery_pin} at handoff.',
            ],
            'delivered' => [
                'title' => 'Package delivered',
                'body' => 'Delivery confirmed. Thank you for using Pikit.',
            ],
            'completed' => [
                'title' => 'Delivery completed',
                'body' => 'Delivery request #{reference} has been marked complete.',
            ],
            'disputed' => [
                'title' => 'Delivery needs attention',
                'body' => 'A support review has been opened for delivery #{reference}.',
            ],
            'failed_pickup' => [
                'title' => 'Pickup could not be completed',
                'body' => 'The rider could not pick up waybill #{waybill_number}. Check your job details for updates.',
            ],
            'failed_delivery' => [
                'title' => 'Delivery could not be completed',
                'body' => 'Delivery #{reference} could not be completed. Check your job details for the latest status.',
            ],
            'cancelled' => [
                'title' => 'Delivery cancelled',
                'body' => 'Delivery request #{reference} has been cancelled.',
            ],
            'refunded' => [
                'title' => 'Refund processed',
                'body' => 'A refund has been processed for delivery #{reference}.',
            ],
        ],
        'feature_flags' => [
            'home_announcements' => false,
            'help_center' => false,
            'legal_pages' => false,
        ],
    ],
    'demo_assets' => [
        'c5a5a46d-4698-4d7b-a69b-fae856e73710' => 'depot-pickup.png',
        'de4ef42f-8fd5-49e9-9569-c939e1a6c712' => 'clear-quote.png',
        '43e48a68-cf6a-4f22-a5a2-f3fd85cd98c1' => 'pin-handoff.png',
    ],

    'notification_placeholders' => [
        'awaiting_payment' => ['reference'],
        'paid' => ['reference'],
        'rider_assigned' => ['rider_name'],
        'at_depot' => ['depot_name'],
        'picked_up' => [],
        'in_transit' => ['dropoff_address'],
        'arrived' => ['delivery_pin'],
        'delivered' => [],
        'completed' => ['reference'],
        'disputed' => ['reference'],
        'failed_pickup' => ['waybill_number'],
        'failed_delivery' => ['reference'],
        'cancelled' => ['reference'],
        'refunded' => ['reference'],
    ],
];

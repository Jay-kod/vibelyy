<?php

return [
    'verification_simulation' => [
        'enabled' => env('PIKIT_VERIFICATION_SIMULATION_ENABLED', false),
        'emails' => array_values(array_filter(array_map(
            static fn (string $email): string => strtolower(trim($email)),
            explode(',', (string) env('PIKIT_VERIFICATION_SIMULATION_EMAILS', ''))
        ))),
    ],
    'test_admin' => [
        'email' => env('PIKIT_TEST_ADMIN_EMAIL', 'admin@pikit.test'),
        'password' => env('PIKIT_TEST_ADMIN_PASSWORD'),
    ],
    'test_customer' => [
        'email' => 'customer@pikit.test',
        'payment_email' => env('PIKIT_TEST_CUSTOMER_PAYMENT_EMAIL'),
    ],
];

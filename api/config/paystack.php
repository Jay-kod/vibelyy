<?php

return [
    'secret_key' => env('PAYSTACK_SECRET_KEY'),
    'public_key' => env('PAYSTACK_PUBLIC_KEY'),
    'payment_url' => env('PAYSTACK_PAYMENT_URL', 'https://api.paystack.co'),
    'callback_url' => env(
        'PAYSTACK_CALLBACK_URL',
        env('APP_ENV', 'local') === 'local'
            ? 'http://127.0.0.1:8001/payments/callback'
            : 'https://pikit.ng/payments/callback'
    ),
];

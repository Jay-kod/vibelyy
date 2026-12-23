<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case INITIALIZED = 'initialized';
    case SUCCESS = 'success';
    case FAILED = 'failed';
    case ABANDONED = 'abandoned';
    case REFUNDED = 'refunded';
}

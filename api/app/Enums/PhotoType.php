<?php

namespace App\Enums;

enum PhotoType: string
{
    case WAYBILL = 'waybill';
    case GOODS_PICKUP = 'goods_pickup';
    case DELIVERY_PROOF = 'delivery_proof';
    case ISSUE = 'issue';
}

<?php

namespace App\Enums;

enum PriceLineType: string
{
    case BASE = 'base';
    case DISTANCE = 'distance';
    case SPEED = 'speed';
    case SIZE = 'size';
    case WAITING = 'waiting';
    case DISCOUNT = 'discount';
}

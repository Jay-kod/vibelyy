<?php

namespace App\Enums;

enum JobStatus: string
{
    case AWAITING_PAYMENT = 'awaiting_payment';
    case PAID = 'paid';
    case RIDER_ASSIGNED = 'rider_assigned';
    case AT_DEPOT = 'at_depot';
    case PICKED_UP = 'picked_up';
    case FAILED_PICKUP = 'failed_pickup';
    case IN_TRANSIT = 'in_transit';
    case ARRIVED = 'arrived';
    case DELIVERED = 'delivered';
    case FAILED_DELIVERY = 'failed_delivery';
    case COMPLETED = 'completed';
    case DISPUTED = 'disputed';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';

    /**
     * Map of allowed transitions for each state.
     *
     * @return array<string, list<self>>
     */
    public static function transitions(): array
    {
        return [
            self::AWAITING_PAYMENT->value => [
                self::PAID,
                self::CANCELLED,
            ],
            self::PAID->value => [
                self::RIDER_ASSIGNED,
                self::CANCELLED,
                self::DISPUTED,
                self::REFUNDED,
            ],
            self::RIDER_ASSIGNED->value => [
                self::AT_DEPOT,
                self::CANCELLED,
                self::DISPUTED,
            ],
            self::AT_DEPOT->value => [
                self::PICKED_UP,
                self::FAILED_PICKUP,
                self::CANCELLED,
                self::DISPUTED,
            ],
            self::FAILED_PICKUP->value => [
                self::REFUNDED,
                self::DISPUTED,
            ],
            self::PICKED_UP->value => [
                self::IN_TRANSIT,
                self::DISPUTED,
            ],
            self::IN_TRANSIT->value => [
                self::ARRIVED,
                self::DISPUTED,
            ],
            self::ARRIVED->value => [
                self::DELIVERED,
                self::FAILED_DELIVERY,
                self::DISPUTED,
            ],
            self::FAILED_DELIVERY->value => [
                self::REFUNDED,
                self::DISPUTED,
            ],
            self::DELIVERED->value => [
                self::COMPLETED,
                self::DISPUTED,
            ],
            self::DISPUTED->value => [
                self::REFUNDED,
                self::COMPLETED,
                self::CANCELLED,
            ],
            self::COMPLETED->value => [],
            self::CANCELLED->value => [
                self::REFUNDED,
            ],
            self::REFUNDED->value => [],
        ];
    }

    /**
     * Check if transitioning from this status to target status is valid.
     */
    public function canTransitionTo(self $target): bool
    {
        $allowed = self::transitions()[$this->value] ?? [];

        return in_array($target, $allowed, true);
    }

    /**
     * Whether the job is in a terminal state.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::REFUNDED], true);
    }
}

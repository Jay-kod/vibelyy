<?php

namespace Tests\Unit;

use App\Enums\JobStatus;
use PHPUnit\Framework\TestCase;

class JobStatusTest extends TestCase
{
    public function test_awaiting_payment_transitions(): void
    {
        $status = JobStatus::AWAITING_PAYMENT;

        $this->assertTrue($status->canTransitionTo(JobStatus::PAID));
        $this->assertTrue($status->canTransitionTo(JobStatus::CANCELLED));
        $this->assertFalse($status->canTransitionTo(JobStatus::DELIVERED));
    }

    public function test_paid_transitions(): void
    {
        $status = JobStatus::PAID;

        $this->assertTrue($status->canTransitionTo(JobStatus::RIDER_ASSIGNED));
        $this->assertTrue($status->canTransitionTo(JobStatus::CANCELLED));
        $this->assertTrue($status->canTransitionTo(JobStatus::DISPUTED));
        $this->assertTrue($status->canTransitionTo(JobStatus::REFUNDED));
        $this->assertFalse($status->canTransitionTo(JobStatus::DELIVERED));
    }

    public function test_terminal_states(): void
    {
        $this->assertTrue(JobStatus::COMPLETED->isTerminal());
        $this->assertTrue(JobStatus::REFUNDED->isTerminal());
        $this->assertFalse(JobStatus::IN_TRANSIT->isTerminal());
    }

    public function test_at_depot_transitions(): void
    {
        $status = JobStatus::AT_DEPOT;

        $this->assertTrue($status->canTransitionTo(JobStatus::PICKED_UP));
        $this->assertTrue($status->canTransitionTo(JobStatus::FAILED_PICKUP));
        $this->assertFalse($status->canTransitionTo(JobStatus::COMPLETED));
    }
}
